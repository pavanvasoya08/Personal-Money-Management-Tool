<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 10 of 64 — users (USR, global). Exactly one Super Admin: unique index on the generated
 * super_admin_marker (U-8). seq/reference: see seq_users and trg_users_reference below.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            DROP SEQUENCE IF EXISTS `seq_users`
            SQL);
        DB::statement(<<<'SQL'
            CREATE SEQUENCE `seq_users` START WITH 1 INCREMENT BY 1 MINVALUE 1 NOCACHE
            SQL);
        Schema::create('users', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->unsignedBigInteger('seq');
            $table->string('reference', 20);
            $table->string('user_type', 30)->default('regular');
            $table->tinyInteger('super_admin_marker')->storedAs('if(`user_type` = \'super_admin\',1,NULL)');
            $table->char('role_id', 26);
            $table->string('full_name', 150);
            $table->string('email', 191);
            $table->dateTime('email_verified_at')->nullable();
            $table->string('mobile', 20)->nullable();
            $table->dateTime('mobile_verified_at')->nullable();
            $table->string('password', 255);
            $table->dateTime('two_factor_enabled_at')->nullable();
            $table->boolean('two_factor_reset_required')->default(0);
            $table->string('profile_photo_path', 255)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 30)->nullable();
            $table->string('address_line', 255)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('country', 100)->nullable();
            $table->string('status', 30)->default('active');
            $table->smallInteger('failed_login_count')->default(0);
            $table->dateTime('locked_until')->nullable();
            $table->dateTime('last_login_at')->nullable();
            $table->string('remember_token', 100)->nullable();
            $table->char('created_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('seq', 'uq_users_seq');
            $table->unique('reference', 'uq_users_reference');
            $table->unique('email', 'uq_users_email');
            $table->unique('super_admin_marker', 'uq_users_super_admin_marker');
            $table->index('role_id', 'ix_users_role');
            $table->index('status', 'ix_users_status');
            $table->index('user_type', 'ix_users_user_type');
            $table->index('created_by', 'ix_users_created_by');

            $table->foreign('role_id', 'fk_users_role')->references('id')->on('roles')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `users` ADD CONSTRAINT `ck_users_failed_login_count` CHECK (`failed_login_count` >= 0)
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER `trg_users_reference` BEFORE INSERT ON `users` FOR EACH ROW
            BEGIN
              SET NEW.`seq` = NEXT VALUE FOR `seq_users`;
              SET NEW.`reference` = CONCAT('USR-', IF(NEW.`seq` < 1000000, LPAD(NEW.`seq`, 6, '0'), NEW.`seq`));
            END
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER `trg_users_immutable` BEFORE UPDATE ON `users` FOR EACH ROW
            BEGIN
              IF NEW.`seq` <> OLD.`seq` OR NEW.`reference` <> OLD.`reference` THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'users.seq and users.reference cannot be changed';
              END IF;
            END
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
        DB::statement(<<<'SQL'
            DROP SEQUENCE IF EXISTS `seq_users`
            SQL);
    }
};
