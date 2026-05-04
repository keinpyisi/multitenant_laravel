<?php

namespace App\Enums;

/**
 * TenantContextKey
 *
 * Enum representing all possible keys stored in TenantContext.
 * This avoids hardcoding string keys and allows for IDE autocompletion.
 *
 * Usage:
 * TenantContext::set(TenantContextKey::TENANT_NAME->value, 'ascon');
 * $name = TenantContext::get(TenantContextKey::TENANT_NAME->value);
 */
enum TenantContextKey: string
{
    case TENANT_ID = 'tenant_id';
    case TENANT_NAME = 'tenant_name';
    case BASIC_AUTH_TOGGLE = 'basic_auth_toggle';
    case SETTINGS = 'settings';
    case GTM = 'gtm';
    case FIREBASE = 'firebase';
    case TRANSLATIONS = 'translations';
    case USER_ID = 'user_id';
    case DASHBOARD_CUT_OFF_DAY = 'dashboard_cut_off_day';
    case BUTTON_COLOR = 'button_color';
    // direct UI tokens (no SETTINGS nesting)
    case BRAND_PRIMARY = 'brand_primary'; // e.g. "bg-emerald-600"
    case BRAND_ACCENT = 'brand_accent'; // e.g. "bg-indigo-500"
    case STATUS_SUCCESS = 'status_success'; // e.g. "bg-emerald-600"
    case STATUS_WARNING = 'status_warning'; // e.g. "bg-amber-500"
    case STATUS_DANGER = 'status_danger'; // e.g. "bg-rose-600"
    case STATUS_INFO = 'status_info'; // e.g. "bg-sky-600"
    case UI_NEUTRAL_HUE = 'ui_neutral_hue'; // e.g. "gray" | "slate" | …
    case UI_SURFACE_BASE = 'ui_surface_base'; // e.g. "bg-white"
    case UI_RADIUS = 'ui_radius'; // "sm|md|lg|xl|2xl|full|none"
    case UI_HEADER_BG = 'ui_header_bg'; // e.g. 'bg-indigo-700'
}
