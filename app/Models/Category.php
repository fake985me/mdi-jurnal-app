<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'parent_id',
    ];

    /**
     * Get products that match this category name
     * Note: Products use VARCHAR category field, not foreign key
     */
    public function getProductsCountAttribute($value = null)
    {
        if (array_key_exists('products_count', $this->attributes)) {
            return (int) $this->attributes['products_count'];
        }

        return Product::where('category', $this->name)->count();
    }

    /**
     * Get subcategories for this category
     */
    public function subCategories()
    {
        return $this->hasMany(SubCategory::class);
    }

    /**
     * Parent category (for multi-level category tree)
     */
    public function parent()
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    /**
     * Child categories (for multi-level category tree)
     */
    public function children()
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    /**
     * Get products through pivot table
     */
    public function products()
    {
        return $this->belongsToMany(Product::class, 'product_category')
            ->withPivot('sub_category_id')
            ->withTimestamps();
    }

    /**
     * Get public products through pivot table
     */
    public function publicProducts()
    {
        return $this->belongsToMany(PublicProduct::class, 'public_product_category')
            ->withPivot('sub_category_id')
            ->withTimestamps();
    }
}
