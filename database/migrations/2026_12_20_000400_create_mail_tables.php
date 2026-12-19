<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Mail: the mail account, templates with their versions, mailings, the mails sent and received.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('delivery', 8)->default('smtp'); // smtp (relay) or direct (MX of the recipient)
            $table->string('smtp_host');
            $table->unsignedSmallInteger('smtp_port')->default(465);
            $table->string('smtp_encryption', 8)->default('ssl'); // ssl (implicit TLS) or tls (STARTTLS)
            $table->string('smtp_username')->nullable();
            $table->text('smtp_password')->nullable(); // encrypted
            $table->string('imap_host')->nullable();
            $table->unsignedSmallInteger('imap_port')->nullable();
            $table->string('imap_username')->nullable();
            $table->text('imap_password')->nullable(); // encrypted
            $table->string('imap_sent_folder')->nullable(); // copy of every sent mail (empty = no copy)
            $table->unsignedInteger('rate_per_minute')->nullable();
            $table->unsignedInteger('rate_per_hour')->nullable();
            $table->unsignedInteger('rate_per_day')->nullable();
            $table->boolean('is_default')->default(false);
            $table->dateTime('last_imap_check_at')->nullable();
            $table->string('dkim_domain')->nullable();
            $table->string('dkim_selector', 63)->nullable();
            $table->text('dkim_private_key')->nullable(); // encrypted, only for direct delivery
            $table->datetimes();
        });

        Schema::create('sender_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('from_name');
            $table->string('from_address');
            $table->string('reply_to')->nullable();
            $table->foreignId('mail_account_id')->constrained()->restrictOnDelete();
            $table->datetimes();
        });

        Schema::create('mail_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('category', 32);
            $table->json('name');
            $table->foreignId('sender_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->string('audience', 16)->default('guardians'); // guardians, person, both
            $table->boolean('is_standard')->default(false);
            $table->unsignedInteger('standard_version')->nullable(); // version of the shipped default it was copied from
            $table->unsignedInteger('version')->default(1);
            $table->boolean('active')->default(true);
            $table->json('attachments')->nullable();
            $table->string('standard_hash', 64)->nullable(); // shipped text this template was compared with last
            $table->string('group', 32)->default('general')->index();
            $table->datetimes();
        });

        Schema::create('mail_template_contents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mail_template_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 5);
            $table->string('subject');
            $table->longText('html');
            $table->longText('text')->nullable(); // generated from html when empty
            $table->datetimes();
            $table->unique(['mail_template_id', 'locale']);
        });

        Schema::create('mail_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mail_template_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('snapshot');
            $table->foreignId('changed_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->dateTime('created_at')->useCurrent();
        });

        Schema::create('organisations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->text('address')->nullable();
            $table->string('email', 190)->nullable();
            $table->text('iban')->nullable();
            $table->string('bic', 11)->nullable();
            $table->string('customer_number', 60)->nullable();
            $table->text('note')->nullable();
            $table->boolean('active')->default(true);
            $table->boolean('is_supplier')->default(false);
            $table->boolean('is_customer')->default(false);
            $table->string('vat_id', 20)->nullable();
            $table->string('contact_person', 120)->nullable();
            $table->boolean('postal_mail')->default(false);
            $table->datetimes();
            $table->unique('name');
        });

        Schema::create('mailings', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('mail_template_id')->constrained()->restrictOnDelete();
            $table->foreignId('sender_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->json('recipients'); // {group_ids: [], event_id: null, statuses: [], person_ids: []}
            $table->string('routing', 16)->default('guardians'); // guardians, person, both
            $table->boolean('one_per_family')->default(true);
            $table->boolean('edit_before_sending')->default(false);
            $table->string('status', 16)->default('draft'); // draft, prepared, sending, sent, cancelled
            $table->dateTime('scheduled_at')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->dateTime('prepared_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->json('attachments')->nullable();
            $table->json('document_ids')->nullable(); // documents of events
            $table->boolean('is_newsletter')->default(false);
            $table->boolean('by_email')->default(true);
            $table->boolean('by_post')->default(true);
            $table->datetimes();
        });

        Schema::create('outgoing_mails', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('sender_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('mail_template_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('template_version')->nullable();
            $table->foreignId('mailing_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->nullable()->constrained()->nullOnDelete(); // recipient
            $table->string('to_address');
            $table->string('to_name')->nullable();
            $table->string('subject');
            $table->longText('html');
            $table->longText('text');
            $table->json('attachments')->nullable();
            $table->string('kind', 16)->default('transactional'); // transactional, mailing, newsletter, notification
            $table->string('status', 16)->default('queued'); // held, queued, sending, sent, failed, bounced, cancelled
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->boolean('edited')->default(false);
            $table->dateTime('send_after')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->string('message_id')->nullable()->index();
            $table->dateTime('imap_copied_at')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->unsignedBigInteger('event_id')->nullable()->index();
            $table->foreignId('organisation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 8)->default('mail');
            $table->dateTime('printed_at')->nullable();
            $table->foreignId('printed_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->datetimes();
            $table->index(['channel', 'status']);
            $table->index(['status', 'send_after']);
        });

        Schema::create('incoming_mails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mail_account_id')->constrained()->cascadeOnDelete();
            $table->string('message_id')->nullable()->index();
            $table->string('in_reply_to')->nullable();
            $table->string('from_address');
            $table->string('subject')->nullable();
            $table->longText('text')->nullable();
            $table->foreignId('person_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('outgoing_mail_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 16)->default('reply'); // reply, bounce
            $table->dateTime('received_at')->nullable();
            $table->datetimes();
        });
    }
};
