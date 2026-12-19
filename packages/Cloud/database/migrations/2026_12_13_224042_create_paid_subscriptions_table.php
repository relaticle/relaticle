<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Stripe can deliver invoice.paid before Cashier creates the subscription.
        Schema::create('paid_subscriptions', function (Blueprint $table): void {
            $table->string('stripe_id')->primary();
            $table->string('invoice_id');
            $table->timestamp('paid_at');
        });
    }
};
