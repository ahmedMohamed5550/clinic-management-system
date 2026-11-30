<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Patient appointments. Patients are identified by manual details (no
     * user account). Every appointment references a doctor AND a clinic,
     * and the service layer verifies the doctor is associated with the
     * clinic through the doctor_clinic pivot before writing. Both foreign
     * keys cascade: deleting a clinic or a doctor removes its appointments.
     *
     * `status` is a regular string column holding the App\Enums\
     * AppointmentStatus backed-enum values (scheduled, completed,
     * cancelled) — the approved approach; database ENUM columns are
     * forbidden.
     */
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('doctor_id')->constrained('doctors')->cascadeOnDelete();
            $table->foreignId('clinic_id')->constrained('clinics')->cascadeOnDelete();
            $table->string('patient_name');
            $table->string('patient_phone')->nullable();
            $table->string('patient_notes')->nullable();
            $table->dateTime('scheduled_at');
            $table->string('status')->default('scheduled');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
