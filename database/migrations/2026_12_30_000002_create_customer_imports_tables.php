<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Imports of customers in progress, and their rows for the comparison afterwards (App\Import). Removed after 30 days. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_imports', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            // The application the customers come from, or null for a CSV file of another origin.
            $table->string('app', 40)->nullable();
            $table->string('title', 200);
            $table->string('status', 20);
            // The CSV file until its columns have been chosen and the import is done, and the choice of columns.
            $table->longText('content')->nullable();
            $table->text('mapping')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->cascadeOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('customer_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_import_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            // The customer's details as they are in the source, checked and shortened to the fields of a customer.
            $table->text('details');
            // What is wrong with the row, as codes.
            $table->string('errors', 500)->default('');
            $table->string('warnings', 500)->default('');
            // A customer that is already here, and why it looks like the same one.
            $table->foreignId('match_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('match_reason', 40)->nullable();
            // Another row of the same import that looks like the same customer.
            $table->unsignedInteger('same_as_row')->nullable();
            // create, complete or skip, as the person has chosen.
            $table->string('action', 20);
            $table->string('outcome', 20)->nullable();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->unique(['customer_import_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_import_rows');
        Schema::dropIfExists('customer_imports');
    }
};
