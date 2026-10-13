<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            CREATE TABLE branch_category_histories (
                id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                company_branch_id BIGINT UNSIGNED NOT NULL,
                category        VARCHAR(10)  NOT NULL,
                effective_from  DATE         NOT NULL,
                changed_by      VARCHAR(255) NULL,
                created_at      TIMESTAMP    NULL,
                updated_at      TIMESTAMP    NULL,
                CONSTRAINT fk_bch_branch
                    FOREIGN KEY (company_branch_id)
                    REFERENCES company_branches(id)
                    ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    public function down(): void
    {
        DB::statement("DROP TABLE IF EXISTS branch_category_histories");
    }
};