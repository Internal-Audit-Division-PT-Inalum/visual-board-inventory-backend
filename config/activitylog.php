<?php

use Spatie\Activitylog\Actions\CleanActivityLogAction;
use Spatie\Activitylog\Actions\LogActivityAction;
use Spatie\Activitylog\Models\Activity;

return [

    'enabled' => env('ACTIVITYLOG_ENABLED', true),

    'clean_after_days' => (int) env('ACTIVITYLOG_CLEAN_AFTER_DAYS', 365),

    'default_log_name' => 'default',

    'default_auth_driver' => null,

    'include_soft_deleted_subjects' => true,

    'activity_model' => Activity::class,

    /*
    |--------------------------------------------------------------------------
    | Global Secret & Noise Exclusion List
    |--------------------------------------------------------------------------
    |
    | Defense-in-depth: never persist credentials, PIN hashes, remember tokens,
    | or timestamp-only churn into the database audit trail.
    |
    */
    'default_except_attributes' => [
        'password',
        'remember_token',
        'pin',
        'updated_at',
    ],

    'buffer' => [
        'enabled' => env('ACTIVITYLOG_BUFFER_ENABLED', false),
    ],

    'actions' => [
        'log_activity' => LogActivityAction::class,
        'clean_log' => CleanActivityLogAction::class,
    ],

];
