<?php

use App\Models\ResturantProduct;
use Illuminate\Support\Facades\DB;

/*
 * The three offers of 2027-01-02 in the four branches: a section «عروض» before every other one, each offer sold by the
 * piece (one piece = one kilo) and taking that kilo from its own size of feseekh, like the earlier offers did.
 * Safe to run again: what is already there is left alone. Run from artisan tinker:
 *   $offers = require base_path('database/menu/offers-20270102/add.php'); print_r($offers());
 */
return function (array $branches = [363, 94, 301, 307]): array {
    // name, description, price, the size it is taken from: [its menu template, its name in the goods list], photo
    $offers = [
        ['عرض المظلومة - كيلو فسيخ 4 أو 5 سمكات', 'كيلو فسيخ 4 أو 5 سمكات بـ 200 بدل 400 جنيه', '200.00', [50, 'فسيخ كيلو 4 سمكات'], 'offer-mazlooma-20270102.jpg'],
        ['عرض المنكسرة - كيلو فسيخ 3 سمكات', 'كيلو فسيخ 3 سمكات بـ 300 بدل 400 جنيه', '300.00', [49, 'فسيخ كيلو 3 سمكات'], 'offer-monkasera-20270102.jpg'],
        ['عرض المقهورة - كيلو فسيخ سمكتين', 'كيلو فسيخ سمكتين بـ 350 بدل 450 جنيه', '350.00', [48, 'فسيخ كيلو سمكتين'], 'offer-maqhoora-20270102.jpg'],
    ];
    return DB::transaction(function () use ($offers, $branches) {
        $now = now(); $done = [];
        $category = DB::table('categories')->where('name_ar', 'عروض')->value('id');
        if (!$category) {
            $category = DB::table('categories')->insertGetId(['added_by' => 1, 'parent_id' => null, 'name_ar' => 'عروض', 'name_en' => 'Offers',
                'status' => 'show', 'order' => (int) DB::table('categories')->min('order') - 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach ($offers as [$name, $description, $price, [$size, $goods], $photo]) {
            $ingredient = DB::table('stock_ingredients')->where('name', $goods)->where('unit', 'kg')->first();
            if (!$ingredient) throw new RuntimeException('No goods item: '.$goods);
            $file = __DIR__.'/'.$photo;
            if (!is_file($file)) throw new RuntimeException('No photo: '.$photo);
            $template = DB::table('products')->where('category_id', $category)->where('name_ar', $name)->value('id')
                ?: DB::table('products')->insertGetId(['added_by' => 1, 'category_id' => $category, 'subcategory_id' => null, 'name_ar' => $name,
                    'name_en' => $name, 'status' => 'show', 'has_clean' => 1, 'created_at' => $now, 'updated_at' => $now]);
            foreach ($branches as $branch) {
                // The same cleaning prices, and the same account, as that size has in this branch.
                $regular = DB::table('resturant_products')->where('resturant_id', $branch)->where('product_id', $size)->first();
                if (!$regular) throw new RuntimeException('No size '.$size.' in branch '.$branch);
                $item = ResturantProduct::withoutGlobalScopes()->where('resturant_id', $branch)->where('product_id', $template)->first();
                if (!$item) {
                    $item = ResturantProduct::withoutGlobalScopes()->create(['added_by' => $regular->added_by, 'resturant_id' => $branch,
                        'product_id' => $template, 'price' => $regular->price, 'product_name' => $name, 'product_description' => $description,
                        'product_price' => $price, 'category_id' => $category, 'status' => 'show', 'highest_rated' => 'no']);
                }
                if (!$item->getFirstMedia('product_image')) $item->addMedia($file)->preservingOriginal()->toMediaCollection('product_image', 'products');
                $recipe = ['branch' => 'f:'.$branch, 'product_id' => $item->id];
                if (!DB::table('branch_stock_recipes')->where($recipe)->exists()) {
                    DB::table('branch_stock_recipes')->insert($recipe + ['unit' => 'piece', 'revision' => 1, 'updated_by' => 1, 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
                        'variants' => json_encode((object) ['0' => [['ingredient_id' => (int) $ingredient->id, 'name' => $ingredient->name, 'unit' => 'kg',
                            'quantity_units' => 1000000, 'measure' => 'g', 'quantity' => '1000']]], JSON_UNESCAPED_UNICODE)]);
                }
                $done[] = $branch.'|'.$item->id.'|'.$price.'|'.$goods;
            }
        }
        return ['category' => $category, 'items' => $done];
    });
};
