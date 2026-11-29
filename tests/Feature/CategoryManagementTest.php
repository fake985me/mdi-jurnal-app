<?php

namespace Tests\Feature;

use App\Models\{Category, Product, SubCategory, User};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

class CategoryManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'access.allowed_emails' => ['admin@example.test'],
        ]);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('role');
            $table->timestamps();
        });
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->foreignId('parent_id')->nullable();
            $table->timestamps();
        });
        Schema::create('sub_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id');
            $table->string('name');
            $table->text('description')->nullable();
            $table->foreignId('parent_id')->nullable();
            $table->timestamps();
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('sku')->nullable();
            $table->string('brand')->nullable();
            $table->string('category')->nullable();
            $table->string('sub_category')->nullable();
            $table->integer('stock')->default(0);
            $table->boolean('is_asset')->default(false);
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('current_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id');
            $table->foreignId('warehouse_id')->nullable();
            $table->integer('quantity')->default(0);
            $table->timestamp('last_updated')->nullable();
            $table->timestamps();
        });
        Schema::create('product_category', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id');
            $table->foreignId('category_id');
            $table->foreignId('sub_category_id')->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'category_id', 'sub_category_id'], 'product_category_unique');
        });

        $this->actingAs(User::create([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'role' => 'superadmin',
        ]), 'sanctum');
    }

    public function test_full_crud_on_categories_and_subcategories_unlinks_products_safely_on_delete(): void
    {
        // 1. Create Category & SubCategories
        $cat = $this->postJson('/api/categories', ['name' => '  XGSPON  ', 'description' => 'Fiber access'])
            ->assertCreated()
            ->assertJsonPath('name', 'XGSPON')
            ->json();

        $cat2 = $this->postJson('/api/categories', ['name' => 'SWITCH'])
            ->assertCreated()
            ->json();

        $olt = $this->postJson('/api/subcategories', [
            'category_id' => $cat['id'],
            'name' => 'OLT',
            'description' => 'Optical Line Terminal',
        ])->assertCreated()->json();

        // Duplicate subcategory in same category is rejected
        $this->postJson('/api/subcategories', [
            'category_id' => $cat['id'],
            'name' => 'olt',
        ])->assertUnprocessable();

        // Attach active & soft-deleted products to XGSPON -> OLT
        $p1 = Product::create(['title' => 'V5808', 'sku' => 'V5808', 'category' => 'XGSPON', 'sub_category' => 'OLT']);
        $pDeleted = Product::create(['title' => 'Old OLT', 'sku' => 'OLD', 'category' => 'XGSPON', 'sub_category' => 'OLT']);
        $pDeleted->delete();
        DB::table('product_category')->insert([
            ['product_id' => $p1->id, 'category_id' => $cat['id'], 'sub_category_id' => $olt['id']],
            ['product_id' => $pDeleted->id, 'category_id' => $cat['id'], 'sub_category_id' => $olt['id']],
        ]);

        // Index counts only active (non-deleted) products
        $list = $this->getJson('/api/categories')->assertOk()->json();
        $xgs = collect($list)->firstWhere('id', $cat['id']);
        $this->assertSame(1, $xgs['products_count']);
        $this->assertSame(1, $xgs['sub_categories'][0]['products_count']);

        // 2. Edit Category & SubCategory syncs legacy product strings & parent category
        $this->putJson('/api/categories/'.$cat['id'], ['name' => 'XGS-PON', 'description' => 'Updated'])
            ->assertOk()
            ->assertJsonPath('name', 'XGS-PON');
        $this->assertSame('XGS-PON', $p1->fresh()->category);

        $this->putJson('/api/subcategories/'.$olt['id'], [
            'category_id' => $cat2['id'],
            'name' => 'OLT Chassis',
            'description' => 'Moved to SWITCH',
        ])->assertOk()->assertJsonPath('name', 'OLT Chassis');
        $this->assertSame('OLT Chassis', $p1->fresh()->sub_category);
        $this->assertSame('SWITCH', $p1->fresh()->category);
        $this->assertEquals($cat2['id'], DB::table('product_category')->where('product_id', $p1->id)->value('category_id'));

        // 3. Delete SubCategory even when used by products -> unlinks sub_category_id cleanly, preserves product!
        $this->deleteJson('/api/subcategories/'.$olt['id'])->assertOk();
        $this->assertDatabaseMissing('sub_categories', ['id' => $olt['id']]);
        $this->assertNotNull($p1->fresh());
        $this->assertNull($p1->fresh()->sub_category);
        $this->assertSame('SWITCH', $p1->fresh()->category);
        $this->assertNull(DB::table('product_category')->where('product_id', $p1->id)->value('sub_category_id'));

        // 4. Delete Category even when used by products -> unlinks category cleanly, preserves product!
        $this->deleteJson('/api/categories/'.$cat2['id'])->assertOk();
        $this->assertDatabaseMissing('categories', ['id' => $cat2['id']]);
        $this->assertNotNull($p1->fresh());
        $this->assertNull($p1->fresh()->category);
        $this->assertSame(0, DB::table('product_category')->where('product_id', $p1->id)->count());
    }

    public function test_deleting_subcategory_and_parent_category_handles_duplicate_pivots_and_children(): void
    {
        $parent = $this->postJson('/api/categories', ['name' => 'Optical Network'])->assertCreated()->json();
        $child = $this->postJson('/api/categories', ['name' => 'Passive Optical', 'parent_id' => $parent['id']])->assertCreated()->json();
        $sub = $this->postJson('/api/subcategories', ['category_id' => $parent['id'], 'name' => 'ONU'])->assertCreated()->json();

        $prod = Product::create(['title' => 'H660GM-A', 'sku' => 'H660GM-A', 'category' => 'Optical Network', 'sub_category' => 'ONU']);
        DB::table('product_category')->insert([
            ['product_id' => $prod->id, 'category_id' => $parent['id'], 'sub_category_id' => null],
            ['product_id' => $prod->id, 'category_id' => $parent['id'], 'sub_category_id' => $sub['id']],
        ]);

        // Deleting subcategory deduplicates existing null-subcategory pivot row instead of violating unique index
        $this->deleteJson('/api/subcategories/'.$sub['id'])->assertOk();
        $this->assertSame(1, DB::table('product_category')->where('product_id', $prod->id)->count());

        // Re-create a subcategory under parent, then delete parent -> promotes child category & removes subcategories
        $sub2 = $this->postJson('/api/subcategories', ['category_id' => $parent['id'], 'name' => 'SFP'])->assertCreated()->json();
        $this->deleteJson('/api/categories/'.$parent['id'])->assertOk();

        $this->assertDatabaseMissing('categories', ['id' => $parent['id']]);
        $this->assertDatabaseMissing('sub_categories', ['id' => $sub2['id']]);
        $this->assertNull(Category::find($child['id'])->parent_id);
    }
}
