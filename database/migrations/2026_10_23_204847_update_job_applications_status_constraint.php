<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlsrv') {
            return;
        }

        DB::statement("ALTER TABLE [job_applications] DROP CONSTRAINT [CK_job_applications_status]");
        DB::statement("
            ALTER TABLE [job_applications] 
            ADD CONSTRAINT [CK_job_applications_status] 
            CHECK ([status] IN ('jpo_pending', 'pending', 'reviewed', 'interview', 'offered', 'hired', 'rejected', 'declined', 'withdrawn'))
        ");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlsrv') {
            return;
        }

        DB::statement("ALTER TABLE [job_applications] DROP CONSTRAINT [CK_job_applications_status]");
        DB::statement("
            ALTER TABLE [job_applications] 
            ADD CONSTRAINT [CK_job_applications_status] 
            CHECK ([status] IN ('pending', 'reviewed', 'interview', 'offered', 'hired', 'rejected', 'declined', 'withdrawn'))
        ");
    }
};