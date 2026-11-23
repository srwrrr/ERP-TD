<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Item extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'sku', 'slug', 'barcode', 'type', 'status', 'brand_id', 'unit', 'has_variants',
        'selling_price', 'regular_price', 'vat_rate', 'purchasing_price', 'available_in_pos', 'available_in_ecommerce',
        'is_saleable', 'is_purchaseable', 'is_returnable', 'is_serialized', 'is_track_inventory',
        'featured', 'reorder_level', 'created_by',
        'warranty_days', 'weight_kg', 'length_cm', 'width_cm', 'height_cm',
        'short_description', 'description', 'key_features', 'meta_title', 'meta_description', 'specification_template_id',
        'review_status', 'published_at', // set only by App\Quality\ReviewWorkflow, never from the item form
    ];

    /** Columns whose changes are written to item_changes (bookkeeping columns are left out). */
    public const TRACKED = [
        'name', 'sku', 'barcode', 'type', 'status', 'brand_id', 'unit', 'selling_price', 'regular_price', 'vat_rate',
        'purchasing_price', 'available_in_pos', 'available_in_ecommerce', 'is_saleable', 'is_purchaseable', 'is_returnable',
        'is_serialized', 'is_track_inventory', 'featured', 'reorder_level', 'warranty_days', 'weight_kg', 'length_cm',
        'width_cm', 'height_cm', 'short_description', 'description', 'key_features', 'meta_title', 'meta_description',
        'specification_template_id', 'review_status', 'published_at',
    ];

    /** Fields shown on the website: changing any of them sends an approved item back for review (FR-Q6). */
    public const CONTENT = [
        'name', 'short_description', 'description', 'key_features', 'meta_title', 'meta_description',
        'specification_template_id', 'brand_id',
    ];

    /** Changes to these need a written reason in Item Quality mode (FR-Q8). */
    public const SENSITIVE = ['selling_price', 'regular_price', 'purchasing_price', 'status'];

    /** Reason for the save in progress; written to item history next to each sensitive field. Not a column. */
    public ?string $changeReason = null;

    protected function casts(): array
    {
        return [
            'has_variants' => 'boolean', 'available_in_pos' => 'boolean', 'available_in_ecommerce' => 'boolean',
            'is_saleable' => 'boolean', 'is_purchaseable' => 'boolean', 'is_returnable' => 'boolean',
            'is_serialized' => 'boolean', 'is_track_inventory' => 'boolean', 'featured' => 'boolean',
            'selling_price' => 'decimal:2', 'regular_price' => 'decimal:2', 'purchasing_price' => 'decimal:2',
            'vat_rate' => 'decimal:2', 'weight_kg' => 'decimal:3', 'length_cm' => 'decimal:2', 'width_cm' => 'decimal:2',
            'height_cm' => 'decimal:2', 'key_features' => 'array',
            'quality_score' => 'decimal:2', 'quality_checked_at' => 'datetime', 'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (Item $item) {
            $item->history()->create(['user_id' => auth()->id(), 'field' => 'created']);
        });

        static::updated(function (Item $item) {
            foreach (array_intersect(array_keys($item->getChanges()), self::TRACKED) as $field) {
                $item->history()->create([
                    'user_id' => auth()->id(), 'field' => $field,
                    'old_value' => self::asText($item->getOriginal($field)), 'new_value' => self::asText($item->getAttribute($field)),
                    'reason' => in_array($field, self::SENSITIVE, true) ? $item->changeReason : null,
                ]);
            }
        });
    }

    private static function asText(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            is_bool($value) => $value ? 'yes' : 'no',
            is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE),
            default => (string) $value,
        };
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ItemVariant::class);
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(Stock::class);
    }

    public function specificationTemplate(): BelongsTo
    {
        return $this->belongsTo(SpecificationTemplate::class);
    }

    public function specifications(): HasMany
    {
        return $this->hasMany(ItemSpecification::class)->orderBy('position');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ItemImage::class)->orderBy('position');
    }

    public function qualityIssues(): HasMany
    {
        return $this->hasMany(QualityIssue::class);
    }

    /** Field-level change history (not "changes": Eloquent already uses $changes internally). */
    public function history(): HasMany
    {
        return $this->hasMany(ItemChange::class)->latest('id');
    }
}
