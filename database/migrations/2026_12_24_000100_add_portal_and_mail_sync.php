<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ClientDesk 0.2.0: the customer portal and email sync. Both are off until a
 * manager turns them on, and every new row is removed with its workspace.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('portal_enabled')->default(false);
            // Sessions that started before the portal was last turned on are ended.
            $table->timestamp('portal_enabled_at')->nullable();
            $table->string('portal_welcome', 1000)->nullable();
            $table->timestamps();
        });

        Schema::create('portal_accesses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            // The address the customer agreed to receive sign-in emails at.
            $table->string('consented_email', 254);
            $table->timestamp('granted_at');
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoked_reason', 40)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            // Raised on every grant and revoke, so older sessions and links stop working.
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->index(['workspace_id', 'revoked_at']);
        });

        Schema::create('portal_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('portal_access_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('access_version');
            $table->char('token_hash', 64)->unique();
            // Kept only so the outbox can rebuild the email; cleared once used or expired.
            $table->text('token_encrypted')->nullable();
            $table->string('purpose', 10)->default('sign_in'); // invite, sign_in
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
            $table->index(['portal_access_id', 'created_at']);
            $table->index('expires_at');
        });

        Schema::create('mail_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->string('host', 255);
            $table->unsignedInteger('port')->default(993);
            $table->string('security', 10)->default('ssl'); // ssl, starttls, none
            $table->string('username', 255);
            $table->text('password_encrypted');
            $table->string('folder', 255)->default('INBOX');
            $table->unsignedSmallInteger('retention_days')->default(365); // 0 keeps the text
            $table->unsignedBigInteger('uidvalidity')->nullable();
            $table->unsignedBigInteger('last_uid')->default(0);
            $table->timestamp('lease_until')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->unsignedInteger('matched_count')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('synced_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            // sha256 of the Message-ID header (or the mailbox position when there is none).
            $table->char('message_key', 64);
            $table->string('direction', 3); // in, out
            $table->string('subject', 255);
            $table->string('from_address', 254);
            $table->timestamp('sent_at');
            $table->timestamp('text_removed_at')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'message_key']);
            $table->index(['workspace_id', 'sent_at']);
        });

        Schema::table('contacts', function (Blueprint $table) {
            // Off for a contact who asked not to have their emails copied in.
            $table->boolean('email_sync')->default(true)->after('notes');
        });

        Schema::table('activities', function (Blueprint $table) {
            // Set when the entry is visible to the customer in the portal.
            $table->timestamp('shared_at')->nullable()->after('occurred_at');
            $table->foreignId('synced_email_id')->nullable()->after('deal_id')->constrained()->nullOnDelete();
            $table->index(['contact_id', 'shared_at']);
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropIndex(['contact_id', 'shared_at']);
            $table->dropConstrainedForeignId('synced_email_id');
            $table->dropColumn('shared_at');
        });
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn('email_sync');
        });
        Schema::dropIfExists('synced_emails');
        Schema::dropIfExists('mail_accounts');
        Schema::dropIfExists('portal_links');
        Schema::dropIfExists('portal_accesses');
        Schema::dropIfExists('crm_settings');
    }
};
