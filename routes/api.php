<?php
use Illuminate\Support\Facades\Route;

Route::get('/test', function () {
    return response()->json([
        'message' => 'Laravel API is working!'
    ]);
});

Route::get('/services', function () {
    return response()->json([
        [
            "id" => 1,
            "title" => "Blood Test"
        ],
        [
            "id" => 2,
            "title" => "Ultrasound"
        ]
    ]);
});

Route::get('/faqs', [App\Http\Controllers\Admin\FaqController::class, 'getPublicFaqs']);
Route::get('/faqs/category/{slug}', [App\Http\Controllers\Admin\FaqController::class, 'getPublicFaqsBySlug']);
Route::get('/blogs', [App\Http\Controllers\BlogApiController::class, 'index']);
Route::get('/blogs/{slug}', [App\Http\Controllers\BlogApiController::class, 'show']);
Route::get('/contact', [App\Http\Controllers\Admin\ContactController::class, 'getPublicContact']);
Route::get('/categories', [App\Http\Controllers\Admin\CategoryController::class, 'getPublicCategories']);
Route::get('/categories/{id}/subcategories', [App\Http\Controllers\Admin\CategoryController::class, 'getSubCategories']);
Route::get('/categories/slug/{slug}/subcategories', [App\Http\Controllers\Admin\CategoryController::class, 'getSubCategoriesBySlug']);
Route::get('/services/category/{slug}', [App\Http\Controllers\Admin\ServiceController::class, 'getPublicServicesBySlug']);
// Must stay above /services/{categorySlug}/{serviceSlug}: both are three
// segments, so a later registration would swallow "slug" as a category slug.
Route::get('/services/slug/{slug}', [App\Http\Controllers\Admin\ServiceController::class, 'getPublicServiceBySlugOnly']);
Route::get('/services/{categorySlug}/{serviceSlug}', [App\Http\Controllers\Admin\ServiceController::class, 'getPublicServiceBySlug']);
Route::get('/cms/page/{page}', [App\Http\Controllers\Admin\CmsController::class, 'getPublicCmsByPage']);
Route::get('/cms/{id}', [App\Http\Controllers\Admin\CmsController::class, 'getPublicCmsById']);
Route::get('/reviews', [App\Http\Controllers\ReviewApiController::class, 'index']);
Route::post('/enquiries', [App\Http\Controllers\EnquiryApiController::class, 'store']);
Route::get('/seos/{page}', [App\Http\Controllers\Admin\SeoController::class, 'getPublicSeoByPage']);
Route::get('/page-seos/{pageName}', [App\Http\Controllers\Admin\PageSeoController::class, 'getPublicPageSeo']);

// "My People" — the family and friends a customer books for.
// These live on this server because the deployed frontend cannot reach MySQL
// directly; Laravel is on this machine and reaches it over localhost.
Route::get('/people', [App\Http\Controllers\Api\PeopleController::class, 'index']);
Route::post('/people', [App\Http\Controllers\Api\PeopleController::class, 'store']);
Route::delete('/people', [App\Http\Controllers\Api\PeopleController::class, 'destroy']);

// The booking wizard's "Continue" step. Lives here for the same reason as
// /people — the database is on this host and Vercel cannot reach it.
Route::get('/assessment', [App\Http\Controllers\Api\AssessmentController::class, 'index']);

Route::post('/bookings', [App\Http\Controllers\Api\BookingController::class, 'store']);
Route::post('/bookings/confirm', [App\Http\Controllers\Api\BookingController::class, 'confirm']);
Route::get('/bookings', [App\Http\Controllers\Api\BookingController::class, 'index']);

// Clinical reports created through the admin portal, listed for the signed-in
// customer's patients on the frontend's "My Bookings" page.
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/reports', [App\Http\Controllers\Api\PatientReportController::class, 'index']);
    // A report's generated PDF (created when the report is saved; regenerated on
    // demand if missing).
    Route::get('/reports/{id}/pdf', [App\Http\Controllers\Api\PatientReportController::class, 'pdf']);
});

// Auth API routes
Route::post('/auth/send-otp', [App\Http\Controllers\Api\AuthController::class, 'sendOtp']);
Route::post('/auth/verify-otp', [App\Http\Controllers\Api\AuthController::class, 'verifyOtp']);
Route::post('/auth/check', [App\Http\Controllers\Api\AuthController::class, 'checkCustomer']);
Route::post('/auth/register', [App\Http\Controllers\Api\AuthController::class, 'register']);
Route::put('/auth/profile', [App\Http\Controllers\Api\AuthController::class, 'updateProfile']);


// Isolated Next.js Administration API Routes
Route::prefix('admin')->group(base_path('routes/admin_api.php'));