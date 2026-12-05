<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class SocialMediaPublication extends Model
{
    protected $fillable=['post_id','page_id','approved_by','approval_hash','status','scheduled_at','claimed_at','published_at','provider_post_id','provider_video_id','processing_state','result_code','mode'];
    protected $hidden=['processing_state','approval_hash'];
    protected function casts(): array
    {
        return ['scheduled_at'=>'datetime','claimed_at'=>'datetime','published_at'=>'datetime','processing_state'=>'encrypted:array'];
    }
    public function page(): BelongsTo
    {
        return $this->belongsTo(SocialMediaPage::class,'page_id');
    }
}
