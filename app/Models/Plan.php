<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'slug', 'description', 'limits', 'is_default'];

    protected function casts(): array
    {
        return [
            'limits' => 'array',
            'is_default' => 'boolean',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function apiKeys(): HasMany
    {
        return $this->hasMany(ApiKey::class);
    }

    /**
     * The limit and window that apply to one endpoint group.
     *
     * @return array{limit: int, window: int}
     */
    public function limitFor(string $group): array
    {
        $configured = $this->limits[$group] ?? null;

        if (! is_array($configured) || ! isset($configured['limit'], $configured['window'])) {
            return [
                'limit' => (int) config('rate_limits.fallback_limit.limit'),
                'window' => (int) config('rate_limits.fallback_limit.window'),
            ];
        }

        return [
            'limit' => max(1, (int) $configured['limit']),
            'window' => max(1, (int) $configured['window']),
        ];
    }

    public static function defaultPlan(): self
    {
        return static::query()->where('is_default', true)->first()
            ?? static::query()->orderBy('id')->firstOrFail();
    }
}
