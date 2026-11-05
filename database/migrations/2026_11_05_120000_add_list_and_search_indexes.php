<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->index('created_at', 'applications_created_at_index');
            $table->index(['department_id', 'created_at'], 'applications_department_created_index');
            $table->index(['department_id', 'status', 'created_at'], 'applications_department_status_created_index');
            $table->index(['department_id', 'priority', 'created_at'], 'applications_department_priority_created_index');
            $table->index(['department_id', 'category_id', 'created_at'], 'applications_department_category_created_index');
            $table->index(['student_id', 'created_at'], 'applications_student_created_index');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->index(['program_id', 'batch'], 'students_program_batch_index');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->index(['department_id', 'name'], 'users_department_name_index');
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->index(['notifiable_type', 'notifiable_id', 'created_at'], 'notifications_notifiable_created_index');
            $table->index(['notifiable_type', 'notifiable_id', 'read_at'], 'notifications_notifiable_read_index');
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropIndex('notifications_notifiable_created_index');
            $table->dropIndex('notifications_notifiable_read_index');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_department_name_index');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->dropIndex('students_program_batch_index');
        });

        Schema::table('applications', function (Blueprint $table) {
            $table->dropIndex('applications_created_at_index');
            $table->dropIndex('applications_department_created_index');
            $table->dropIndex('applications_department_status_created_index');
            $table->dropIndex('applications_department_priority_created_index');
            $table->dropIndex('applications_department_category_created_index');
            $table->dropIndex('applications_student_created_index');
        });
    }
};
