<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ClientDesk tables. Every row carries workspace_id and is removed with its
 * workspace. Owners point at users; a removed member's records stay and can
 * be reassigned by a manager.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('website', 255)->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            // Names are not unique: two companies may share a name and are never merged by it.
            $table->index(['workspace_id', 'name']);
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 160);
            $table->string('email', 254);
            $table->string('normalized_email', 254);
            $table->string('phone', 40)->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('lead_state', 20)->default('new'); // new, contacted, qualified, disqualified
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'normalized_email']);
            $table->index(['workspace_id', 'owner_id']);
            $table->index(['workspace_id', 'lead_state']);
        });

        Schema::create('pipelines', function (Blueprint $table) {
            $table->id();
            // One pipeline per workspace, so totals always share one currency.
            $table->foreignId('workspace_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->char('currency', 3);
            $table->timestamps();
        });

        Schema::create('stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pipeline_id')->constrained()->cascadeOnDelete();
            $table->string('label', 60);
            $table->string('kind', 10); // open, won, lost
            // Set to the kind for the won and lost stages and null for open ones,
            // so the database keeps exactly one of each outcome per pipeline.
            $table->string('outcome', 10)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['pipeline_id', 'outcome']);
            $table->index(['pipeline_id', 'position']);
        });

        Schema::create('deals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stage_id')->constrained()->restrictOnDelete();
            $table->string('title', 160);
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('amount_minor')->default(0);
            $table->timestamp('closed_at')->nullable();
            $table->string('lost_reason', 500)->nullable();
            $table->string('previous_outcome', 10)->nullable(); // won or lost before the last reopen
            // Set only for deals created by qualifying a lead: one deal per conversion.
            $table->string('conversion_key', 100)->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'conversion_key']);
            $table->index(['workspace_id', 'owner_id']);
            $table->index(['workspace_id', 'stage_id']);
            $table->index(['workspace_id', 'closed_at']);
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deal_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 20); // note, call, email, meeting, state, qualified, stage, won, lost, reopened, follow_up
            $table->text('note')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->index(['contact_id', 'occurred_at']);
        });

        Schema::create('reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 160);
            $table->timestamp('due_at');
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'owner_id', 'completed_at', 'due_at']);
        });

        Schema::create('imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assign_to_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('original_name', 255);
            $table->string('source_path', 191)->nullable(); // private temporary file, cleared after apply or expiry
            $table->char('source_digest', 64);
            $table->json('mapping_json');
            $table->json('preview_json')->nullable();
            $table->json('result_json')->nullable();
            $table->string('status', 20)->default('previewed'); // previewed, applied, rejected, expired
            $table->unsignedSmallInteger('row_count')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'status']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('imports');
        Schema::dropIfExists('reminders');
        Schema::dropIfExists('activities');
        Schema::dropIfExists('deals');
        Schema::dropIfExists('stages');
        Schema::dropIfExists('pipelines');
        Schema::dropIfExists('contacts');
        Schema::dropIfExists('companies');
    }
};
