<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Throwable;

class PlatformSetting extends Model
{
    protected $fillable = [
        'key',
        'value',
    ];

    protected $casts = [
        'value' => 'array',
    ];

    public static function defaults(): array
    {
        return [
            'serp_quotas' => [
                'free' => ['daily' => 3, 'monthly' => 10],
                'starter' => ['daily' => 10, 'monthly' => 50],
                'agency_pro' => ['daily' => 30, 'monthly' => 200],
                'enterprise' => ['daily' => 150, 'monthly' => 1500],
                'agency_internal' => ['daily' => 99999, 'monthly' => 999999],
            ],
            'serp_cache' => [
                'enabled' => true,
                'ttl_hours' => 12,
                'default_depth' => 30,
            ],
            'registration' => [
                'allow_public_registration' => (bool) config('app.allow_public_registration', true),
                'default_signup_plan' => (string) config('saas.default_signup_plan', 'free'),
                'free_tier_default_applied' => true,
            ],
            'payment' => [
                'bkash_number' => '01610296460',
                'bkash_type' => 'Personal (Send Money)',
                'usd_to_bdt_rate' => 120,
            ],
        ];
    }

    public static function getValue(string $key, mixed $fallback = null): mixed
    {
        $defaults = self::defaults();
        $defaultVal = $fallback ?? ($defaults[$key] ?? null);

        try {
            $row = self::where('key', $key)->first();
            if (!$row || $row->value === null) {
                return $defaultVal;
            }

            if (is_array($defaultVal) && is_array($row->value)) {
                $merged = array_replace_recursive($defaultVal, $row->value);

                // One-time automatic migration: legacy DB rows saved before the Free Plan existed
                // stored default_signup_plan='agency_pro'. Upgrade those legacy rows to 'free' once,
                // while still honoring any explicit Admin changes going forward.
                if ($key === 'registration' && empty($row->value['free_tier_default_applied'])) {
                    if (($merged['default_signup_plan'] ?? '') === 'agency_pro') {
                        $merged['default_signup_plan'] = 'free';
                    }
                    $merged['free_tier_default_applied'] = true;
                    $row->update(['value' => $merged]);
                }

                return $merged;
            }

            return $row->value;
        } catch (Throwable) {
            return $defaultVal;
        }
    }

    public static function setValue(string $key, mixed $value): self
    {
        return self::updateOrCreate(
            ['key' => $key],
            ['value' => $value]
        );
    }

    public static function getAllMerged(): array
    {
        $defaults = self::defaults();
        $result = [];
        foreach (array_keys($defaults) as $key) {
            $result[$key] = self::getValue($key, $defaults[$key]);
        }
        return $result;
    }
}
