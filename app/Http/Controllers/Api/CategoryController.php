<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\PublicProduct;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index(Request $request)
    {
        $query = Category::with([
            'subCategories' => fn ($q) => $q->orderBy('name')->with([
                'products' => fn ($pq) => $pq->select('products.id', 'products.title', 'products.sku', 'products.brand', 'products.stock')->orderBy('products.title'),
            ]),
            'children',
        ]);

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%")
                  ->orWhereHas('subCategories', fn ($sq) => $sq->where('name', 'like', "%{$search}%"));
            });
        }

        $categories = $query->orderBy('name')->get();
        $hasProductsDeletedAt = Schema::hasColumn('products', 'deleted_at');
        $hasPublicDeletedAt = Schema::hasTable('public_products') && Schema::hasColumn('public_products', 'deleted_at');

        $categories->each(function ($category) use ($hasProductsDeletedAt, $hasPublicDeletedAt) {
            $subCategoryIds = $category->subCategories
                ? $category->subCategories->pluck('id')->filter()->values()->all()
                : [];

            $productQuery = DB::table('product_category')
                ->join('products', 'products.id', '=', 'product_category.product_id')
                ->when($hasProductsDeletedAt, fn ($q) => $q->whereNull('products.deleted_at'))
                ->when(!empty($subCategoryIds), function ($q) use ($category, $subCategoryIds) {
                    $q->where(function ($subQuery) use ($category, $subCategoryIds) {
                        $subQuery->where('product_category.category_id', $category->id)
                            ->orWhereIn('product_category.sub_category_id', $subCategoryIds);
                    });
                }, function ($q) use ($category) {
                    $q->where('product_category.category_id', $category->id);
                });

            $category->products_count = $productQuery->distinct()->count('product_category.product_id');

            if (Schema::hasTable('public_product_category') && Schema::hasTable('public_products')) {
                $category->public_products_count = DB::table('public_product_category')
                    ->join('public_products', 'public_products.id', '=', 'public_product_category.public_product_id')
                    ->when($hasPublicDeletedAt, fn ($q) => $q->whereNull('public_products.deleted_at'))
                    ->when(!empty($subCategoryIds), function ($q) use ($category, $subCategoryIds) {
                        $q->where(function ($subQuery) use ($category, $subCategoryIds) {
                            $subQuery->where('public_product_category.category_id', $category->id)
                                ->orWhereIn('public_product_category.sub_category_id', $subCategoryIds);
                        });
                    }, function ($q) use ($category) {
                        $q->where('public_product_category.category_id', $category->id);
                    })
                    ->distinct()
                    ->count('public_product_category.public_product_id');
            } else {
                $category->public_products_count = 0;
            }

            if ($category->subCategories) {
                $category->subCategories->each(function ($subCategory) use ($hasProductsDeletedAt, $hasPublicDeletedAt) {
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
            }
        });

        return response()->json($categories);
    }

    public function store(Request $request)
    {
        $request->merge([
            'name' => trim((string) $request->input('name', '')),
            'description' => $request->filled('description') ? trim((string) $request->input('description')) : null,
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')],
            'description' => 'nullable|string|max:1000',
            'parent_id' => 'nullable|exists:categories,id',
        ]);

        $category = Category::create($validated);
        $category->setRelation('subCategories', collect());
        $category->setAttribute('products_count', 0);
        $category->setAttribute('public_products_count', 0);

        return response()->json($category, 201);
    }

    public function show($id)
    {
        $category = Category::with('subCategories')->findOrFail($id);
        $category->setAttribute('products_count', DB::table('products')
            ->when(Schema::hasColumn('products', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->where('category', $category->name)
            ->count());

        return response()->json($category);
    }

    public function update(Request $request, $id)
    {
        $category = Category::findOrFail($id);

        $request->merge([
            'name' => trim((string) $request->input('name', '')),
            'description' => $request->filled('description') ? trim((string) $request->input('description')) : null,
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')->ignore($category->id)],
            'description' => 'nullable|string|max:1000',
            'parent_id' => 'nullable|exists:categories,id',
        ]);

        if (!empty($validated['parent_id']) && (int) $validated['parent_id'] === (int) $category->id) {
            return response()->json([
                'message' => 'Kategori tidak dapat menjadi induk bagi dirinya sendiri.',
            ], 422);
        }

        return DB::transaction(function () use ($category, $validated) {
            $oldName = $category->name;
            $category->update($validated);

            if ($oldName !== $category->name) {
                DB::table('products')->where('category', $oldName)->update(['category' => $category->name]);
                if (Schema::hasTable('public_products') && Schema::hasColumn('public_products', 'category')) {
                    DB::table('public_products')->where('category', $oldName)->update(['category' => $category->name]);
                }
            }

            return response()->json($category->load('subCategories'));
        });
    }

    public function destroy($id)
    {
        $category = Category::with('subCategories')->findOrFail($id);

        DB::transaction(function () use ($category) {
            $subIds = $category->subCategories->pluck('id')->all();

            // Collect affected products before detaching pivot rows so legacy VARCHAR fields stay consistent
            $affectedProductIds = Schema::hasTable('product_category')
                ? DB::table('product_category')
                    ->where('category_id', $category->id)
                    ->when(!empty($subIds), fn ($q) => $q->orWhereIn('sub_category_id', $subIds))
                    ->pluck('product_id')
                    ->unique()
                    ->all()
                : [];

            if (Schema::hasTable('product_category')) {
                DB::table('product_category')
                    ->where('category_id', $category->id)
                    ->when(!empty($subIds), fn ($q) => $q->orWhereIn('sub_category_id', $subIds))
                    ->delete();
            }

            DB::table('products')
                ->where('category', $category->name)
                ->update(['category' => null, 'sub_category' => null]);

            if (!empty($affectedProductIds)) {
                foreach (Product::withTrashed()->whereIn('id', $affectedProductIds)->get() as $product) {
                    $firstPivot = Schema::hasTable('product_category')
                        ? $product->productCategories()->with(['category', 'subCategory'])->first()
                        : null;
                    $product->category = $firstPivot?->category?->name;
                    $product->sub_category = $firstPivot?->subCategory?->name;
                    $product->saveQuietly();
                }
            }

            if (Schema::hasTable('public_product_category')) {
                $affectedPublicIds = DB::table('public_product_category')
                    ->where('category_id', $category->id)
                    ->when(!empty($subIds), fn ($q) => $q->orWhereIn('sub_category_id', $subIds))
                    ->pluck('public_product_id')
                    ->unique()
                    ->all();

                DB::table('public_product_category')
                    ->where('category_id', $category->id)
                    ->when(!empty($subIds), fn ($q) => $q->orWhereIn('sub_category_id', $subIds))
                    ->delete();

                if (Schema::hasTable('public_products')) {
                    DB::table('public_products')
                        ->where('category', $category->name)
                        ->update(['category' => null, 'sub_category' => null]);

                    if (!empty($affectedPublicIds)) {
                        foreach (PublicProduct::withTrashed()->whereIn('id', $affectedPublicIds)->get() as $pubProduct) {
                            $firstPivot = $pubProduct->productCategories()->with(['category', 'subCategory'])->first();
                            $pubProduct->category = $firstPivot?->category?->name;
                            $pubProduct->sub_category = $firstPivot?->subCategory?->name;
                            $pubProduct->saveQuietly();
                        }
                    }
                }
            }

            // Promote any child categories rather than blocking deletion
            if (Schema::hasColumn('categories', 'parent_id')) {
                Category::where('parent_id', $category->id)->update(['parent_id' => $category->parent_id]);
            }

            $category->subCategories()->delete();
            $category->delete();
        });

        return response()->json(['message' => 'Kategori berhasil dihapus.']);
    }
}
