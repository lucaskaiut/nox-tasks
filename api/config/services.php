<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'mcp' => [
        'rate_limit' => (int) env('MCP_RATE_LIMIT', 120),
    ],

    'crm_inbound' => [
        'secret' => env('CRM_INBOUND_WEBHOOK_SECRET'),
        'default_tenant_uuid' => env('CRM_INBOUND_DEFAULT_TENANT_UUID'),
        'notify_project_id' => env('CRM_INBOUND_NOTIFY_PROJECT_ID'),
        'notify_assignee_id' => env('CRM_INBOUND_NOTIFY_ASSIGNEE_ID'),
    ],

    'whatsapp_inbound' => [
        'secret' => env('WHATSAPP_INBOUND_WEBHOOK_SECRET'),
        'default_tenant_uuid' => env('WHATSAPP_INBOUND_DEFAULT_TENANT_UUID'),
        'triage_assignee_uuid' => env('WHATSAPP_TRIAGE_ASSIGNEE_UUID', '14fafe03-a834-4566-9542-5410245f475b'),
        'unknown_client_project_uuid' => env('WHATSAPP_UNKNOWN_CLIENT_PROJECT_UUID'),
        'unknown_client_project_name' => env('WHATSAPP_UNKNOWN_CLIENT_PROJECT_NAME', 'Nox — Operação e Comercial'),
        'media_download_timeout' => (int) env('WHATSAPP_MEDIA_DOWNLOAD_TIMEOUT', 30),
    ],

    'falow' => [
        'base_url' => env('FALOW_BASE_URL', 'https://api.falow.api.br/api'),
        'timeout' => (int) env('FALOW_TIMEOUT', 25),
    ],

    'paperclip' => [
        'activity_hmac_secret' => env('PAPERCLIP_ACTIVITY_HMAC_SECRET'),
        'default_tenant_uuid' => env('PAPERCLIP_DEFAULT_TENANT_UUID'),
    ],

];
