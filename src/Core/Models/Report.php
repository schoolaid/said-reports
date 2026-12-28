<?php

namespace Said\ReportHub\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Said\ReportHub\Enums\ReportRole;
use Said\ReportHub\Services\ReportManager;

class Report extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'said_reports';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'slug',
        'title',
        'description',
        'role',
        'active',
    ];

    protected $casts = [
        'role' => ReportRole::class,
        'active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => ReportManager::clearCache());
        static::deleted(fn () => ReportManager::clearCache());
    }

    /**
     * Get the users that have access to this report.
     *
     * @return BelongsToMany
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(config('auth.providers.users.model'), 'said_report_users', 'report_id', 'user_id');
    }
}
