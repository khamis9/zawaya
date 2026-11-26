<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Postgres doesn't index foreign keys by itself. These columns are filtered or
 * joined on (supplier order lines on every supplier list and ledger, area
 * filters and merges, "collected this month", purge checks) and grew a scan
 * with every row. The causer index serves a user's activity tab, newest first.
 */
return new class extends Migration
{
    /**
     * @var array<string, list<string|list<string>>>
     */
    private const array INDEXES = [
        'supplier_order_lines' => ['supplier_order_id'],
        'supplier_orders' => ['customer_id'],
        'customers' => ['area_id'],
        'suppliers' => ['area_id'],
        'payments' => ['paid_on'],
        'preform_line_pieces' => ['furniture_model_piece_id'],
        'showroom_display_item_pieces' => ['furniture_model_piece_id'],
        'activity_log' => [['causer_type', 'causer_id', 'created_at']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes): void {
                foreach ($indexes as $columns) {
                    $blueprint->index($columns);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes): void {
                foreach ($indexes as $columns) {
                    $blueprint->dropIndex((array) $columns);
                }
            });
        }
    }
};
