<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

// Who may see what is decided by Employee::visibleTo and the gates in
// AppServiceProvider. Records of other companies do not exist for a user, see
// the trait BelongsToTenant.
Route::middleware('auth:sanctum')->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::get('auth/me', [AuthController::class, 'me']);

    Route::get('dashboard', DashboardController::class);

    Route::apiResource('employees', EmployeeController::class);
    Route::get('employees/{employee}/risk', [EmployeeController::class, 'risk']);

    Route::get('departments', [DepartmentController::class, 'index']);

    Route::get('attendance', [AttendanceController::class, 'index']);
    Route::get('attendance/stats', [AttendanceController::class, 'stats']);
    Route::post('attendance/check-in', [AttendanceController::class, 'checkIn']);
    Route::post('attendance/check-out', [AttendanceController::class, 'checkOut']);

    Route::get('leaves', [LeaveController::class, 'index']);
    Route::post('leaves', [LeaveController::class, 'store']);
    Route::post('leaves/{leave}/approve', [LeaveController::class, 'approve']);
    Route::post('leaves/{leave}/reject', [LeaveController::class, 'reject']);

    Route::middleware('can:manage-company')->group(function () {
        Route::post('users', [AuthController::class, 'createUser']);
        Route::post('departments', [DepartmentController::class, 'store']);
        Route::put('departments/{department}', [DepartmentController::class, 'update']);
        Route::delete('departments/{department}', [DepartmentController::class, 'destroy']);
        Route::post('departments/{department}/positions', [DepartmentController::class, 'storePosition']);
        Route::post('attendance/detect-anomalies', [AttendanceController::class, 'detectAnomalies']);
        Route::get('leaves/forecast', [LeaveController::class, 'forecast']);
        Route::get('reports', [ReportController::class, 'index']);
        Route::post('reports', [ReportController::class, 'store']);
        Route::get('reports/{report}/download', [ReportController::class, 'download']);
    });

    Route::post('chat/data', [ChatController::class, 'data']);
    Route::post('chat/policy', [ChatController::class, 'policy']);
    Route::get('chat/history', [ChatController::class, 'history']);
});
