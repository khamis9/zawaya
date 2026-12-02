<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Product categories and living-room sizes become lists the client manages.
     * Records keep the key they already hold, so nothing is rewritten.
     */
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 30)->unique();
            $table->string('name_ar', 60);
            $table->string('name_en', 60)->nullable();
            $table->string('layout', 20);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('living_room_sizes', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 20)->unique();
            $table->string('name_ar', 60);
            $table->string('name_en', 60)->nullable();
            $table->boolean('has_side')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::table('furniture_model_pieces', function (Blueprint $table): void {
            $table->unsignedSmallInteger('length_cm')->nullable();
            $table->unsignedSmallInteger('depth_cm')->nullable();
        });

        Schema::table('production_order_items', function (Blueprint $table): void {
            $table->unsignedSmallInteger('length_cm')->nullable();
            $table->unsignedSmallInteger('depth_cm')->nullable();
            $table->string('side', 10)->nullable();
        });

        $now = now();

        $categories = [
            ['living_rooms', 'الصالونات', 'Living rooms', 'living_room'],
            ['bedrooms', 'غرف النوم', 'Bedrooms', 'bedroom'],
            ['dining_rooms', 'غرف السفرة', 'Dining rooms', 'generic'],
            ['kitchens', 'المطابخ', 'Kitchens', 'generic'],
            ['tables', 'الطاولات', 'Tables', 'generic'],
            ['curtains', 'الستائر', 'Curtains', 'generic'],
            ['other', 'أخرى', 'Other', 'generic'],
        ];

        DB::table('product_categories')->insert(array_map(
            fn (array $row, int $order): array => [
                'key' => $row[0],
                'name_ar' => $row[1],
                'name_en' => $row[2],
                'layout' => $row[3],
                'sort_order' => $order,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $categories,
            array_keys($categories),
        ));

        $sizes = [
            ['large', 'كبير', 'Large', false],
            ['medium', 'وسط', 'Medium', false],
            ['small', 'صغير', 'Small', false],
            ['pouf', 'بوف', 'Pouf', false],
            ['chaise_longue', 'شيزلونغ', 'Chaise longue', false],
            ['corner', 'زاوية', 'Corner', true],
            ['chairs', 'كراسي', 'Chairs', false],
        ];

        DB::table('living_room_sizes')->insert(array_map(
            fn (array $row, int $order): array => [
                'key' => $row[0],
                'name_ar' => $row[1],
                'name_en' => $row[2],
                'has_side' => $row[3],
                'sort_order' => $order,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $sizes,
            array_keys($sizes),
        ));
    }

    public function down(): void
    {
        Schema::table('production_order_items', function (Blueprint $table): void {
            $table->dropColumn(['length_cm', 'depth_cm', 'side']);
        });

        Schema::table('furniture_model_pieces', function (Blueprint $table): void {
            $table->dropColumn(['length_cm', 'depth_cm']);
        });

        Schema::dropIfExists('living_room_sizes');
        Schema::dropIfExists('product_categories');
    }
};
