<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customers and what belongs to them. The `demo` column marks the rows of the suite demo (App\Demo\SuiteDemo). Ids are
 * never used again: other applications refer to `customer:<id>`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('organization_name', 200)->nullable();
            $table->boolean('demo')->default(false);
            $table->string('suite_import_id', 100)->nullable();
            $table->timestamp('suite_imported_at')->nullable();
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('color', 20)->default('slate');
            $table->string('description')->nullable();
            $table->boolean('demo')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->boolean('demo')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20)->default('organization');
            $table->string('name', 200);
            $table->string('business_id', 50)->nullable();
            $table->string('customer_number', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('website')->nullable();
            $table->string('address', 500)->nullable();
            // Empty when it is the same as the address.
            $table->string('billing_address', 500)->nullable();
            $table->string('billing_email')->nullable();
            $table->unsignedSmallInteger('payment_term_days')->nullable();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('archived_at')->nullable()->index();
            // A customer that was merged into another one is kept, so that its id leads to the remaining customer.
            $table->foreignId('merged_into_id')->nullable()->index()->constrained('customers')->restrictOnDelete();
            $table->timestamp('merged_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            // For finding duplicates (App\Customers\Keys): calculated on every save.
            $table->string('name_key', 200)->default('')->index();
            $table->string('business_id_key', 50)->default('')->index();
            $table->string('number_key', 40)->default('')->index();
            $table->string('email_key')->default('')->index();
            $table->boolean('demo')->default(false)->index();
            $table->timestamps();
            $table->index('name');
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('title', 100)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('demo')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('customer_tag', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->boolean('demo')->default(false)->index();
            $table->unique(['customer_id', 'tag_id']);
        });

        // What has happened with the customer, written by people: notes, calls, emails, meetings and visits.
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('happened_on', 10)->index();
            $table->text('body');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('demo')->default(false)->index();
            $table->timestamps();
        });

        // Where else the customer is known: the record of another application that it was brought from, or that a person
        // has named.
        Schema::create('customer_references', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('app', 40);
            $table->string('record_id', 80);
            $table->string('title', 200);
            $table->string('url', 500)->nullable();
            $table->boolean('demo')->default(false)->index();
            $table->timestamps();
            $table->unique(['app', 'record_id']);
        });

        // Pairs that a person has checked and found to be different customers; the smaller id first.
        Schema::create('customer_distinctions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('other_id')->constrained('customers')->cascadeOnDelete();
            $table->boolean('demo')->default(false)->index();
            $table->timestamps();
            $table->unique(['customer_id', 'other_id']);
        });

        // Who did what and when. Names of the changed fields, never their contents, and no foreign key to the customer: a
        // row stays when the customer is deleted, and then has no personal data of the customer. The application only adds
        // rows.
        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->string('event', 40)->index();
            $table->unsignedBigInteger('customer_id')->nullable()->index();
            $table->unsignedBigInteger('other_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('fields', 500)->nullable();
            $table->unsignedInteger('count')->nullable();
            $table->boolean('demo')->default(false)->index();
            $table->timestamp('happened_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['audit_events', 'customer_distinctions', 'customer_references', 'activities', 'customer_tag', 'contacts', 'customers', 'tags', 'categories', 'settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
