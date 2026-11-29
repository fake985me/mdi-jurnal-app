<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\PublicProduct;
use App\Models\SubCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SubCategoryController extends Controller
{
    public function index(Request $request)
    {
        $query = SubCategory::with(['category', 'parent', 'children']);

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where('name', 'like', "%{$search}%");
        }

        $subCategories = $query->orderBy('name')->get();
        $hasProductsDeletedAt = Schema::hasColumn('products', 'deleted_at');
        $hasPublicDeletedAt = Schema::hasTable('public_products') && Schema::hasColumn('public_products', 'deleted_at');

        $subCategories->each(function ($subCategory) use ($hasProductsDeletedAt, $hasPublicDeletedAt) {
            $subCategory->products_count = DB::table('product_category')
                ->join('products', 'products.id', '=', 'product_category.product_id')
                ->when($hasProductsDeletedAt, fn ($q) => $q->whereNull('products.deleted_at'))
                ->where('product_category.sub_category_id', $subCategory->id)
                ->distinct()
                ->count('product_category.product_id');

            $subCategory->public_products_count = (Schema::hasTable('public_product_category') && Schema::hasTable('public_products'))
                ? DB::table('public_product_category')
                    ->join('public_products', 'public_products.id', '=', 'public_product_category.public_product_id')
                    ->when($hasPublicDeletedAt, fn ($q) => $q->whereNull('public_products.deleted_at'))
                    ->where('public_product_category.sub_category_id', $subCategory->id)
                    ->distinct()
                    ->count('public_product_category.public_product_id')
                : 0;
        });

        return response()->json($subCategories);
    }

    public function store(Request $request)
    {
        $request->merge([
            'name' => trim((string) $request->input('name', '')),
            'description' => $request->filled('description') ? trim((string) $request->input('description')) : null,
        ]);

        $validated = $request->validate([
            'category_id' => 'required|exists:categories,id',
            'name' => 'required|string|max:100',
            'description' => 'nullable|string|max:1000',
            'parent_id' => 'nullable|exists:sub_categories,id',
        ]);

        $exists = SubCategory::where('category_id', $validated['category_id'])
            ->where('parent_id', $validated['parent_id'] ?? null)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($validated['name'])])
            ->exists();

        if ($exists) {
            return response()->json([
                'message' => 'Subkategori dengan nama ini sudah ada pada kategori tersebut.',
            ], 422);
        }

        $subCategory = SubCategory::create($validated);
        $subCategory->load('category');
        $subCategory->setAttribute('products_count', 0);
        $subCategory->setAttribute('public_products_count', 0);

        return response()->json($subCategory, 201);
    }

    public function show($id)
    {
        $subCategory = SubCategory::with('category')->findOrFail($id);

        $subCategory->products_count = DB::table('product_category')
            ->join('products', 'products.id', '=', 'product_category.product_id')
            ->when(Schema::hasColumn('products', 'deleted_at'), fn ($q) => $q->whereNull('products.deleted_at'))
            ->where('product_category.sub_category_id', $id)
            ->distinct()
            ->count('product_category.product_id');

        $subCategory->public_products_count = (Schema::hasTable('public_product_category') && Schema::hasTable('public_products'))
            ? DB::table('public_product_category')
                ->join('public_products', 'public_products.id', '=', 'public_product_category.public_product_id')
                ->when(Schema::hasColumn('public_products', 'deleted_at'), fn ($q) => $q->whereNull('public_products.deleted_at'))
                ->where('public_product_category.sub_category_id', $id)
                ->distinct()
                ->count('public_product_category.public_product_id')
            : 0;

        return response()->json($subCategory);
    }

    public function update(Request $request, $id)
    {
        $subCategory = SubCategory::with('category')->findOrFail($id);

        $request->merge([
            'name' => trim((string) $request->input('name', '')),
            'description' => $request->filled('description') ? trim((string) $request->input('description')) : null,
        ]);

        $validated = $request->validate([
            'category_id' => 'sometimes|required|exists:categories,id',
            'name' => 'required|string|max:100',
            'description' => 'nullable|string|max:1000',
            'parent_id' => 'nullable|exists:sub_categories,id',
        ]);

        if (!empty($validated['parent_id']) && (int) $validated['parent_id'] === (int) $subCategory->id) {
            return response()->json([
                'message' => 'Subkategori tidak dapat menjadi induk bagi dirinya sendiri.',
            ], 422);
        }

        $categoryId = (int) ($validated['category_id'] ?? $subCategory->category_id);
        $parentId = array_key_exists('parent_id', $validated) ? $validated['parent_id'] : $subCategory->parent_id;

        $exists = SubCategory::where('category_id', $categoryId)
            ->where('parent_id', $parentId)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($validated['name'])])
            ->where('id', '!=', $subCategory->id)
            ->exists();

        if ($exists) {
            return response()->json([
                'message' => 'Subkategori dengan nama ini sudah ada pada kategori tersebut.',
            ], 422);
        }

        return DB::transaction(function () use ($subCategory, $validated, $categoryId) {
            $oldName = $subCategory->name;
            $oldCategoryId = (int) $subCategory->category_id;

            $subCategory->update($validated);
            $subCategory->load('category');

            if ($oldCategoryId !== $categoryId && Schema::hasTable('product_category')) {
                DB::table('product_category')
                    ->where('sub_category_id', $subCategory->id)
                    ->update(['category_id' => $categoryId]);

                if (Schema::hasTable('public_product_category')) {
                    DB::table('public_product_category')
                        ->where('sub_category_id', $subCategory->id)
                        ->update(['category_id' => $categoryId]);
                }
            }

            if ($oldName !== $subCategory->name || $oldCategoryId !== $categoryId) {
                DB::table('products')->where('sub_category', $oldName)->update([
                    'sub_category' => $subCategory->name,
                    'category' => $subCategory->category?->name,
                ]);
                if (Schema::hasTable('public_products') && Schema::hasColumn('public_products', 'sub_category')) {
                    DB::table('public_products')->where('sub_category', $oldName)->update([
                        'sub_category' => $subCategory->name,
                        'category' => $subCategory->category?->name,
                    ]);
                }
            }

            return response()->json($subCategory);
        });
    }

    public function destroy($id)
    {
        $subCategory = SubCategory::with('category')->findOrFail($id);

        DB::transaction(function () use ($subCategory) {
            $affectedProductIds = Schema::hasTable('product_category')
                ? DB::table('product_category')->where('sub_category_id', $subCategory->id)->pluck('product_id')->unique()->all()
                : [];

            if (Schema::hasTable('product_category')) {
                // Keep each product linked to the parent category (sub_category_id = null), avoiding duplicate null rows
                foreach (DB::table('product_category')->where('sub_category_id', $subCategory->id)->get() as $pivot) {
                    $alreadyHasParentOnly = DB::table('product_category')
                        ->where('product_id', $pivot->product_id)
                        ->where('category_id', $pivot->category_id)
                        ->whereNull('sub_category_id')
                        ->exists();
                    if ($alreadyHasParentOnly) {
                        DB::table('product_category')->where('id', $pivot->id)->delete();
                    } else {
                        DB::table('product_category')->where('id', $pivot->id)->update(['sub_category_id' => null]);
                    }
                }
            }

            DB::table('products')->where('sub_category', $subCategory->name)->update(['sub_category' => null]);

            if (!empty($affectedProductIds)) {
                foreach (Product::withTrashed()->whereIn('id', $affectedProductIds)->get() as $product) {
                    $firstPivot = Schema::hasTable('product_category')
                        ? $product->productCategories()->with(['category', 'subCategory'])->first()
                        : null;
                    $product->category = $firstPivot?->category?->name ?? $product->category;
                    $product->sub_category = $firstPivot?->subCategory?->name;
                    $product->saveQuietly();
                }
            }

            if (Schema::hasTable('public_product_category')) {
                $affectedPublicIds = DB::table('public_product_category')
                    ->where('sub_category_id', $subCategory->id)
                    ->pluck('public_product_id')
                    ->unique()
                    ->all();

                foreach (DB::table('public_product_category')->where('sub_category_id', $subCategory->id)->get() as $pivot) {
                    $alreadyHasParentOnly = DB::table('public_product_category')
                        ->where('public_product_id', $pivot->public_product_id)
                        ->where('category_id', $pivot->category_id)
                        ->whereNull('sub_category_id')
                        ->exists();
                    if ($alreadyHasParentOnly) {
                        DB::table('public_product_category')->where('id', $pivot->id)->delete();
                    } else {
                        DB::table('public_product_category')->where('id', $pivot->id)->update(['sub_category_id' => null]);
                    }
                }

                if (Schema::hasTable('public_products')) {
                    DB::table('public_products')->where('sub_category', $subCategory->name)->update(['sub_category' => null]);
                    if (!empty($affectedPublicIds)) {
                        foreach (PublicProduct::withTrashed()->whereIn('id', $affectedPublicIds)->get() as $pubProduct) {
                            $firstPivot = $pubProduct->productCategories()->with(['category', 'subCategory'])->first();
                            $pubProduct->category = $firstPivot?->category?->name ?? $pubProduct->category;
                            $pubProduct->sub_category = $firstPivot?->subCategory?->name;
                            $pubProduct->saveQuietly();
                        }
                    }
                }
            }

            if (Schema::hasColumn('sub_categories', 'parent_id')) {
                SubCategory::where('parent_id', $subCategory->id)->update(['parent_id' => $subCategory->parent_id]);
            }

            $subCategory->delete();
        });

        return response()->json(['message' => 'Subkategori berhasil dihapus.']);
    }
}
