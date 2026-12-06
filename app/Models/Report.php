<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Report extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'location',
        'latitude',
        'longitude',
        'proof_photo_path',
        'resolution_photo_path',
        'resolution_note',
        'resolved_at',
        'ai_defect_class',
        'ai_defect_type',
        'ai_confidence',
        'ai_detections',
        'ai_description',
        'maintenance_recommendation',
        'ai_analysis_model',
        'description',
        'severity',
        'status'
    ];

    protected $appends = [
        'proof_photo_url',
        'resolution_photo_url',
    ];

    protected $casts = [
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'ai_confidence' => 'float',
        'ai_detections' => 'array',
        'resolved_at' => 'datetime',
    ];

    public function getProofPhotoUrlAttribute(): ?string
    {
        return $this->proof_photo_path
            ? asset('storage/'.$this->proof_photo_path)
            : null;
    }

    /* "After" photo proving the repair; null until an admin resolves the report. */
    public function getResolutionPhotoUrlAttribute(): ?string
    {
        return $this->resolution_photo_path
            ? asset('storage/'.$this->resolution_photo_path)
            : null;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function reposts()
    {
        return $this->belongsToMany(User::class, 'report_reposts')->withTimestamps();
    }

    public function scopeWithCommunityActivity($query, int $userId)
    {
        return $query->withCount('reposts')
            ->withMax('reposts as last_reposted_at', 'report_reposts.created_at')
            ->withExists(['reposts as has_reposted' => fn ($q) => $q->where('users.id', $userId)]);
    }

}
