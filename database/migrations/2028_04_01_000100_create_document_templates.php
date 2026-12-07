<?php

use App\Support\Documents\DocumentTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Package 20: templates of invoices and letters with a block editor. Every installation gets two standard templates – the
 * invoice (with the GiroCode) and the letter of "To print" exactly as Kasmin printed them before – and the settings
 * "invoice" and "letter" point to them, so nothing printed changes with the update. A second run changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('document_templates')) {
            Schema::create('document_templates', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120)->unique();
                $table->string('kind', 16); // invoice, letter
                $table->string('design', 40);
                $table->json('page')->nullable();
                $table->json('blocks')->nullable();
                $table->dateTime('edited_at')->nullable(); // null: a standard template as Kasmin made it
                $table->foreignId('created_by_id')->nullable()->constrained('people')->nullOnDelete();
                $table->datetimes(); // never TIMESTAMP (it ends in 2038)
            });
        }
        if (Schema::hasTable('system_meta')) {
            DocumentTemplates::installStandard(); // in the language of the installation; the installer makes them again in its own
        }
    }
};
