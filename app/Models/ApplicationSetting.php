<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Table 16: application_settings — key-value configuration managed by the Super Admin; changes
 * audited.
 *
 * Deletion: configuration/content (class E).
 */
class ApplicationSetting extends Model
{
    protected $table = 'application_settings';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    public const CREATED_AT = null;

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'key',
        'value',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'array',
        ];
    }

    /** Read one setting's decoded JSON value. */
    public static function valueOf(string $key, mixed $default = null): mixed
    {
        $setting = static::query()->find($key);

        return $setting === null ? $default : $setting->value;
    }
}
