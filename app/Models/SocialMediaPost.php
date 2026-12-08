<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SocialMediaPost extends Model
{
    public const STATUSES=['draft'=>'Draft','scheduled'=>'Scheduled','processing'=>'Processing','publishing'=>'Publishing','published'=>'Published','unconfirmed'=>'Unconfirmed','failed'=>'Failed','cancelled'=>'Cancelled'];
    protected $fillable=['created_by','body','page_ids','version','status','publishing_body','shorten_urls'];
    protected function casts(): array
    {
        return ['page_ids'=>'array','version'=>'integer','shorten_urls'=>'boolean'];
    }
    public function publishingBody(): string
    {
        return $this->publishing_body ?? $this->body;
    }

    public function publications(): HasMany
    {
        return $this->hasMany(SocialMediaPublication::class,'post_id');
    }
    public function attachments(): HasMany
    {
        return $this->hasMany(SocialMediaAttachment::class,'post_id');
    }
}
