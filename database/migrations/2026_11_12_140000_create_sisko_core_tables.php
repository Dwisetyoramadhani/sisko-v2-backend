<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('uuid')->unique();
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });
        Schema::create('user_roles', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'role_id']);
        });
        Schema::create('academic_years', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')->unique();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });
        Schema::create('classes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('grade')->nullable();
            $table->foreignUuid('academic_year_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['name', 'academic_year_id']);
        });
        Schema::create('students', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('student_number')->unique();
            $table->string('name');
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 1)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('class_members', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('class_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->timestamps();
            $table->unique(['class_id', 'student_id', 'starts_on']);
            $table->index(['student_id', 'ends_on']);
        });
        Schema::create('teachers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('employee_number')->unique();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('subjects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')->unique();
            $table->string('code')->unique();
            $table->timestamps();
        });
        Schema::create('school_holidays', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->date('date')->unique();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('class_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role');
            $table->foreignUuid('academic_year_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->timestamps();
            $table->index(['class_id', 'role', 'academic_year_id']);
        });
        Schema::create('schedules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('class_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('teacher_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('academic_year_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('room')->nullable();
            $table->timestamps();
            $table->index(['weekday', 'starts_at', 'ends_at']);
        });
        Schema::create('teaching_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('schedule_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('class_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('teacher_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('subject_id')->constrained()->cascadeOnDelete();
            $table->date('session_date');
            $table->time('starts_at')->nullable();
            $table->time('ends_at')->nullable();
            $table->string('status')->default('scheduled');
            $table->timestamps();
            $table->unique(['schedule_id', 'session_date']);
        });
        Schema::create('permission_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('student_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->text('reason');
            $table->string('document_path')->nullable();
            $table->string('submitter_name');
            $table->string('submitter_relationship');
            $table->foreignId('receiving_staff_id')->constrained('users');
            $table->timestamp('received_at');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('school_days')->default(0);
            $table->string('status')->default('pending');
            $table->foreignId('verified_by')->nullable()->constrained('users');
            $table->timestamp('verified_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'starts_on', 'ends_on']);
        });
        Schema::create('daily_attendances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('student_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('class_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('status');
            $table->foreignId('recorded_by')->constrained('users');
            $table->foreignUuid('permission_request_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['student_id', 'date']);
        });
        Schema::create('teacher_attendances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('teaching_session_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignUuid('teacher_id')->constrained()->cascadeOnDelete();
            $table->string('status');
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamps();
        });
        Schema::create('subject_attendances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('teaching_session_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained()->cascadeOnDelete();
            $table->string('status');
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();
            $table->unique(['teaching_session_id', 'student_id']);
        });
        Schema::create('teaching_journals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('teaching_session_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('material');
            $table->text('activities');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('teaching_session_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description');
            $table->string('attachment_path')->nullable();
            $table->dateTime('deadline')->nullable();
            $table->string('distribution_status')->default('pending');
            $table->foreignId('distributed_by')->nullable()->constrained('users');
            $table->timestamp('distributed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('violation_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')->unique();
            $table->timestamps();
        });
        Schema::create('violations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('student_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('category_id')->constrained('violation_categories');
            $table->text('description');
            $table->dateTime('occurred_at');
            $table->string('location')->nullable();
            $table->string('evidence_path')->nullable();
            $table->foreignId('reporter_id')->constrained('users');
            $table->string('follow_up_status')->default('open');
            $table->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->string('resource_type');
            $table->string('resource_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->text('reason')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['resource_type', 'resource_id']);
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['notifications', 'audit_logs', 'violations', 'violation_categories', 'assignments', 'teaching_journals', 'subject_attendances', 'teacher_attendances', 'daily_attendances', 'permission_requests', 'teaching_sessions', 'schedules', 'class_assignments', 'school_holidays', 'subjects', 'teachers', 'class_members', 'students', 'classes', 'academic_years', 'user_roles', 'roles'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('uuid'));
    }
};
