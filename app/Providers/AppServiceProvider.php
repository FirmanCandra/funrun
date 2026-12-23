<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (app()->runningInConsole()) {
            return;
        }

        try {
            $schema = \Illuminate\Support\Facades\Schema::class;

            if ($schema::hasTable('users') && ! $schema::hasColumn('users', 'plain_password')) {
                $schema::table('users', function ($table) {
                    $table->string('plain_password')->nullable()->after('password');
                });
            }

            if (! $schema::hasTable('vouchers')) {
                $schema::create('vouchers', function ($table) {
                    $table->id();
                    $table->string('code')->unique();
                    $table->string('name')->nullable();
                    $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
                    $table->string('discount_type')->default('fixed');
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

            if ($schema::hasTable('orders') && ! $schema::hasColumn('orders', 'voucher_code')) {
                $schema::table('orders', function ($table) {
                    $table->string('voucher_code')->nullable()->after('total_amount');
                    $table->decimal('discount_amount', 12, 2)->default(0)->after('voucher_code');
                });
            }

            if ($schema::hasTable('event_form_fields') && ! $schema::hasColumn('event_form_fields', 'applicable_categories')) {
                $schema::table('event_form_fields', function ($table) {
                    $table->json('applicable_categories')->nullable()->after('required');
                });
            }
        } catch (\Throwable $e) {
            // Abaikan jika database belum siap
        }
    }
}
