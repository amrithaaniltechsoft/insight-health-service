<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminApi;

/*
|--------------------------------------------------------------------------
| Next.js Administration Portal API Routes
|--------------------------------------------------------------------------
| All routes in this file are automatically prefixed with 'admin'
| and served under /api/admin/*
|
*/

// Public Admin Auth Routes
Route::post('/login', [AdminApi\AuthController::class, 'login']);

// Protected Admin API Routes (Sanctum Auth + Staff Role Enforcement)
Route::middleware(['auth:sanctum', 'role:super_admin,administrator,reception,clinician'])->group(function () {
    Route::get('/me', [AdminApi\AuthController::class, 'me']);
    Route::post('/logout', [AdminApi\AuthController::class, 'logout']);
    Route::put('/change-password', [AdminApi\AuthController::class, 'changePassword']);

    // System Notifications (all staff)
    Route::get('/notifications', [AdminApi\NotificationController::class, 'index']);
    Route::put('/notifications/mark-all-read', [AdminApi\NotificationController::class, 'markAllAsRead']);
    Route::put('/notifications/{id}/read', [AdminApi\NotificationController::class, 'markAsRead']);

    // Shared Read-Only Catalog / Settings / Schedule Lookups
    Route::get('/appointments/booked-slots', [AdminApi\AppointmentController::class, 'bookedSlots']);
    Route::get('/appointments', [AdminApi\AppointmentController::class, 'index']);
    Route::put('/appointments/{id}', [AdminApi\AppointmentController::class, 'update']);

    Route::get('/patients/check-email', [AdminApi\PatientController::class, 'checkEmail']);
    Route::get('/patients/search', [AdminApi\PatientController::class, 'search']);
    Route::get('/patients', [AdminApi\PatientController::class, 'patientsIndex']);
    Route::get('/patients/{id}', [AdminApi\PatientController::class, 'showPatient']);

    Route::get('/patients/{patientId}/medical-files', [AdminApi\PatientMedicalFileController::class, 'index']);
    Route::post('/patients/{patientId}/medical-files', [AdminApi\PatientMedicalFileController::class, 'store']);
    Route::delete('/patients/{patientId}/medical-files/{fileId}', [AdminApi\PatientMedicalFileController::class, 'destroy']);

    Route::get('/staff', [AdminApi\StaffController::class, 'index']);
    Route::get('/clinics', [AdminApi\ClinicController::class, 'index']);
    Route::get('/services', [AdminApi\ServiceController::class, 'index']);
    Route::get('/categories', [AdminApi\ServiceController::class, 'categories']);
    Route::get('/schedules', [AdminApi\ScheduleController::class, 'index']);
    Route::post('/schedules', [AdminApi\ScheduleController::class, 'store']);
    Route::get('/settings', [AdminApi\SettingController::class, 'show']);

    // Clinical Routes (Super Admin, Administrator, Clinician)
    Route::middleware(['role:super_admin,administrator,clinician'])->group(function () {
        Route::get('/patients/{patientId}/clinical-reports', [AdminApi\PatientClinicalReportController::class, 'index']);
        Route::post('/patients/{patientId}/clinical-reports', [AdminApi\PatientClinicalReportController::class, 'store']);
        Route::get('/patients/{patientId}/clinical-reports/{reportId}', [AdminApi\PatientClinicalReportController::class, 'show']);
        Route::get('/patients/{patientId}/clinical-reports/{reportId}/pdf', [AdminApi\PatientClinicalReportController::class, 'pdf']);
        Route::delete('/patients/{patientId}/clinical-reports/{reportId}', [AdminApi\PatientClinicalReportController::class, 'destroy']);
        Route::get('/patients/{patientId}/clinical-report-options', [AdminApi\PatientClinicalReportController::class, 'reportOptions']);

        Route::get('/clinical-notes/{appointmentId}', [AdminApi\ClinicalNoteController::class, 'showByAppointment']);
        Route::post('/clinical-notes/{appointmentId}', [AdminApi\ClinicalNoteController::class, 'storeOrUpdate']);
        Route::get('/patients/{patientId}/clinical-notes', [AdminApi\ClinicalNoteController::class, 'indexByPatient']);
        Route::post('/patients/{patientId}/clinical-notes', [AdminApi\ClinicalNoteController::class, 'storeForPatient']);
        Route::put('/patients/{patientId}/clinical-notes/{noteId}', [AdminApi\ClinicalNoteController::class, 'updateForPatient']);
    });

    // Reception + Admin Operations (No Clinician access)
    Route::middleware(['role:super_admin,administrator,reception'])->group(function () {
        Route::get('/overview/stats', [AdminApi\OverviewController::class, 'stats']);

        Route::post('/appointments', [AdminApi\AppointmentController::class, 'store']);
        Route::delete('/appointments/{id}', [AdminApi\AppointmentController::class, 'destroy']);
        Route::get('/appointments/calendar', [AdminApi\AppointmentController::class, 'calendar']);
        Route::post('/appointments/{id}/add-service', [AdminApi\AppointmentController::class, 'addService']);
        Route::post('/appointments/{id}/pay', [AdminApi\AppointmentController::class, 'pay']);

        Route::post('/patients/create-under-customer', [AdminApi\PatientController::class, 'createUnderCustomer']);
        Route::post('/patients/create-with-customer', [AdminApi\PatientController::class, 'createWithCustomer']);
        Route::post('/patients', [AdminApi\PatientController::class, 'store']);
        Route::put('/patients/{id}', [AdminApi\PatientController::class, 'updatePatient']);

        Route::get('/customers', [AdminApi\PatientController::class, 'customersIndex']);
        Route::post('/customers', [AdminApi\PatientController::class, 'store']);
        Route::get('/customers/{id}', [AdminApi\PatientController::class, 'showCustomer']);
        Route::put('/customers/{id}', [AdminApi\PatientController::class, 'updateCustomer']);

        Route::get('/payments', [AdminApi\PaymentController::class, 'index']);
        Route::post('/payments', [AdminApi\PaymentController::class, 'store']);
    });

    // Admin-Only Operations (Super Admin, Administrator)
    Route::middleware(['role:super_admin,administrator'])->group(function () {
        Route::post('/staff', [AdminApi\StaffController::class, 'store']);
        Route::put('/staff/{id}', [AdminApi\StaffController::class, 'update']);
        Route::put('/staff/{id}/reset-password', [AdminApi\StaffController::class, 'resetPassword']);

        Route::post('/clinics', [AdminApi\ClinicController::class, 'store']);
        Route::put('/clinics/{id}', [AdminApi\ClinicController::class, 'update']);

        Route::post('/payments/{id}/refund', [AdminApi\PaymentController::class, 'refund']);

        Route::post('/services', [AdminApi\ServiceController::class, 'store']);
        Route::put('/services/{id}', [AdminApi\ServiceController::class, 'update']);

        Route::get('/reports/analytics', [AdminApi\ReportController::class, 'analytics']);

        Route::put('/settings', [AdminApi\SettingController::class, 'update']);

        // Digital Forms & Service Packages
        Route::get('/forms', [AdminApi\FormBundleController::class, 'indexForms']);
        Route::post('/forms', [AdminApi\FormBundleController::class, 'storeForm']);
        Route::put('/forms/{id}', [AdminApi\FormBundleController::class, 'updateForm']);
        Route::delete('/forms/{id}', [AdminApi\FormBundleController::class, 'destroyForm']);

        Route::get('/packages', [AdminApi\FormBundleController::class, 'indexPackages']);
        Route::post('/packages', [AdminApi\FormBundleController::class, 'storePackage']);
        Route::put('/packages/{id}', [AdminApi\FormBundleController::class, 'updatePackage']);
        Route::delete('/packages/{id}', [AdminApi\FormBundleController::class, 'destroyPackage']);
    });
});
