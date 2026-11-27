<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Private: only staff see it. Used for the 13+ check and NSFW filtering.
            $table->date('birthdate')->nullable()->after('email_verified_at');

            // Which Rules and Terms the member agreed to, and when.
            $table->string('rules_version', 50)->nullable()->after('birthdate');
            $table->timestamp('rules_accepted_at')->nullable()->after('rules_version');
            $table->string('terms_version', 50)->nullable()->after('rules_accepted_at');
            $table->timestamp('terms_accepted_at')->nullable()->after('terms_version');

            // Staff decision on the account.
            $table->timestamp('approved_at')->nullable()->after('approval_status');
            $table->foreignId('approved_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            $table->text('approval_note')->nullable()->after('approved_by');
        });

        // Seam for "Sign in with Google" (Laravel Socialite, a later item): one
        // row per linked outside sign-in. Nothing writes here yet.
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 30);
            $table->string('provider_user_id');
            $table->string('email')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'provider_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_accounts');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn([
                'birthdate', 'rules_version', 'rules_accepted_at', 'terms_version',
                'terms_accepted_at', 'approved_at', 'approval_note',
            ]);
        });
    }
};
