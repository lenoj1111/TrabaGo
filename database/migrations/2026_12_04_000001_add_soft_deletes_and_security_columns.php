<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('jobseekers')) {
            Schema::table('jobseekers', function (Blueprint $table) {
                if (!Schema::hasColumn('jobseekers', 'deleted_at')) {
                    $table->timestamp('deleted_at')->nullable();
                }
                if (!Schema::hasColumn('jobseekers', 'created_at')) {
                    $table->timestamp('created_at')->nullable();
                }
                if (!Schema::hasColumn('jobseekers', 'updated_at')) {
                    $table->timestamp('updated_at')->nullable();
                }
                if (!Schema::hasColumn('jobseekers', 'ai_screening_status')) {
                    $table->string('ai_screening_status', 30)->nullable();
                }
                if (!Schema::hasColumn('jobseekers', 'ai_screening_notes')) {
                    $table->text('ai_screening_notes')->nullable();
                }
            });
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (!Schema::hasColumn('users', 'deleted_at')) {
                    $table->timestamp('deleted_at')->nullable();
                }
                if (!Schema::hasColumn('users', 'email_verified_at')) {
                    $table->timestamp('email_verified_at')->nullable();
                }
            });
        }

        if (Schema::hasTable('job_postings')) {
            Schema::table('job_postings', function (Blueprint $table) {
                if (!Schema::hasColumn('job_postings', 'application_link')) {
                    $table->string('application_link', 500)->nullable();
                }
                if (!Schema::hasColumn('job_postings', 'ai_screening_status')) {
                    $table->string('ai_screening_status', 30)->nullable();
                }
                if (!Schema::hasColumn('job_postings', 'ai_screening_notes')) {
                    $table->text('ai_screening_notes')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('jobseekers')) {
            Schema::table('jobseekers', function (Blueprint $table) {
                foreach (['deleted_at', 'ai_screening_status', 'ai_screening_notes'] as $col) {
                    if (Schema::hasColumn('jobseekers', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                foreach (['deleted_at', 'email_verified_at'] as $col) {
                    if (Schema::hasColumn('users', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('job_postings')) {
            Schema::table('job_postings', function (Blueprint $table) {
                foreach (['application_link', 'ai_screening_status', 'ai_screening_notes'] as $col) {
                    if (Schema::hasColumn('job_postings', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
