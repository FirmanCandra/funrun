<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vouchers')) {
            Schema::create('vouchers', function (Blueprint $table) {
                $table->id();
                $table->string('code')->unique();
                $table->string('name')->nullable();
                $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
                $table->string('discount_type')->default('fixed'); // fixed | percent
                $table->decimal('discount_value', 12, 2)->default(0);
                $table->decimal('max_discount', 12, 2)->nullable();
                $table->decimal('min_purchase', 12, 2)->default(0);
                $table->unsignedInteger('usage_limit')->nullable();
                $table->unsignedInteger('used_count')->default(0);
                $table->date('valid_from')->nullable();
                $table->date('valid_until')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (! Schema::hasColumn('orders', 'voucher_code')) {
                    $table->string('voucher_code')->nullable()->after('total_amount');
                }
                if (! Schema::hasColumn('orders', 'discount_amount')) {
                    $table->decimal('discount_amount', 12, 2)->default(0)->after('voucher_code');
                }
            });
        }

        if (Schema::hasTable('event_form_fields') && ! Schema::hasColumn('event_form_fields', 'applicable_categories')) {
            Schema::table('event_form_fields', function (Blueprint $table) {
                $table->json('applicable_categories')->nullable()->after('required');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('event_form_fields') && Schema::hasColumn('event_form_fields', 'applicable_categories')) {
            Schema::table('event_form_fields', function (Blueprint $table) {
                $table->dropColumn('applicable_categories');
            });
        }

        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (Schema::hasColumn('orders', 'discount_amount')) {
                    $table->dropColumn('discount_amount');
                }
                if (Schema::hasColumn('orders', 'voucher_code')) {
                    $table->dropColumn('voucher_code');
                }
            });
        }

        Schema::dropIfExists('vouchers');
    }
};
