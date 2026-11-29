<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

it('displays published products on the storefront catalog', function (): void {
    $publishedProduct = Product::factory()->create([
        'title' => 'Mastering Laravel 13',
        'is_published' => true,
    ]);

    $response = $this->get('/');

    $response->assertOk();
    $response->assertInertia(
        fn (Assert $page) => $page
            ->component('Products/Index')
            ->has('products.data', 1)
            ->where('products.data.0.id', $publishedProduct->id)
    );
});

it('does not leak unpublished products on the catalog', function (): void {
    Product::factory()->create([
        'title' => 'Unpublished Draft Ebook',
        'is_published' => false,
    ]);
    Product::factory()->create([
        'title' => 'Published Ebook',
        'is_published' => true,
    ]);

    $response = $this->get('/');

    $response->assertOk();
    $response->assertInertia(
        fn (Assert $page) => $page
            ->component('Products/Index')
            ->has('products.data', 1)
            ->where('products.data.0.title', 'Published Ebook')
    );
});

it('filters catalog products by category slug', function (): void {
    $techCategory = Category::factory()->create(['name' => 'Technology', 'slug' => 'technology', 'is_active' => true]);
    $cookCategory = Category::factory()->create(['name' => 'Cooking', 'slug' => 'cooking', 'is_active' => true]);

    $techProduct = Product::factory()->create([
        'category_id' => $techCategory->id,
        'title' => 'Modern PHP Guide',
        'is_published' => true,
    ]);
    Product::factory()->create([
        'category_id' => $cookCategory->id,
        'title' => 'Delicious Recipes',
        'is_published' => true,
    ]);

    $response = $this->get('/?category=technology');

    $response->assertOk();
    $response->assertInertia(
        fn (Assert $page) => $page
            ->component('Products/Index')
            ->has('products.data', 1)
            ->where('products.data.0.id', $techProduct->id)
    );
});

it('searches products by title and author', function (): void {
    $targetProduct = Product::factory()->create([
        'title' => 'Refactoring Systems',
        'author' => 'Martin Fowler',
        'is_published' => true,
    ]);
    Product::factory()->create([
        'title' => 'Design Patterns',
        'author' => 'Gang of Four',
        'is_published' => true,
    ]);

    $response = $this->get('/?search=Fowler');

    $response->assertOk();
    $response->assertInertia(
        fn (Assert $page) => $page
            ->component('Products/Index')
            ->has('products.data', 1)
            ->where('products.data.0.id', $targetProduct->id)
    );
});

it('displays product detail page for a published product', function (): void {
    $product = Product::factory()->create([
        'title' => 'Domain Driven Design with PHP',
        'is_published' => true,
    ]);

    $response = $this->get("/products/{$product->slug}");

    $response->assertOk();
    $response->assertInertia(
        fn (Assert $page) => $page
            ->component('Products/Show')
            ->where('product.id', $product->id)
            ->where('product.title', 'Domain Driven Design with PHP')
    );
});

it('returns 404 for unpublished product detail page', function (): void {
    $product = Product::factory()->create([
        'is_published' => false,
    ]);

    $response = $this->get("/products/{$product->slug}");

    $response->assertNotFound();
});

it('searches catalog case-insensitively and treats percent wildcard as literal', function (): void {
    $target = Product::factory()->create([
        'title' => 'Deep Dive Into Rust',
        'author' => 'Clara Evans',
        'description' => 'Memory-safe systems engineering guide.',
        'is_published' => true,
    ]);
    Product::factory()->create([
        'title' => 'CSS Layout Patterns',
        'author' => 'Dan Lee',
        'description' => 'Visual grid design manual.',
        'is_published' => true,
    ]);

    foreach (['rust', 'clara', 'systems'] as $term) {
        $this->get('/?search='.urlencode($term))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Products/Index')
                    ->has('products.data', 1)
                    ->where('products.data.0.id', $target->id)
            );
    }

    $this->get('/?search='.urlencode('%'))
        ->assertOk()
        ->assertInertia(
            fn (Assert $page) => $page
                ->component('Products/Index')
                ->has('products.data', 0)
        );

    if (DB::connection()->getDriverName() === 'pgsql') {
        $percentProduct = Product::factory()->create([
            'title' => '50% Faster Queries',
            'is_published' => true,
        ]);

        $this->get('/?search='.urlencode('%'))
            ->assertOk()
            ->assertInertia(
                fn (Assert $page) => $page
                    ->component('Products/Index')
                    ->has('products.data', 1)
                    ->where('products.data.0.id', $percentProduct->id)
            );
    }
});
