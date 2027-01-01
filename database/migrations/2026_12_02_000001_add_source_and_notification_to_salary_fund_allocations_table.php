<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('salary_fund_allocations')) {
            return;
        }

        Schema::table('salary_fund_allocations', function (Blueprint $table) {
            if (!Schema::hasColumn('salary_fund_allocations', 'parent_fund_id')) {
                $table->unsignedBigInteger('parent_fund_id')->nullable()->after('id');
                $table->index('parent_fund_id');
            }
            if (!Schema::hasColumn('salary_fund_allocations', 'fund_source')) {
                $table->string('fund_source', 30)->default('dana_gaji')->after('hospital');
            }
            if (!Schema::hasColumn('salary_fund_allocations', 'reimbursement_id')) {
                $table->unsignedBigInteger('reimbursement_id')->nullable()->after('fund_source');
                $table->index('reimbursement_id');
            }
            if (!Schema::hasColumn('salary_fund_allocations', 'recipient_seen_at')) {
                $table->timestamp('recipient_seen_at')->nullable()->after('notes');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('salary_fund_allocations')) {
            return;
        }

        Schema::table('salary_fund_allocations', function (Blueprint $table) {
            if (Schema::hasColumn('salary_fund_allocations', 'recipient_seen_at')) {
                $table->dropColumn('recipient_seen_at');
            }
            if (Schema::hasColumn('salary_fund_allocations', 'reimbursement_id')) {
                $table->dropIndex(['reimbursement_id']);
                $table->dropColumn('reimbursement_id');
            }
            if (Schema::hasColumn('salary_fund_allocations', 'fund_source')) {
                $table->dropColumn('fund_source');
            }
            if (Schema::hasColumn('salary_fund_allocations', 'parent_fund_id')) {
                $table->dropIndex(['parent_fund_id']);
                $table->dropColumn('parent_fund_id');
            }
        });
    }
};
