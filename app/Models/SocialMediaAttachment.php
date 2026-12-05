<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class SocialMediaAttachment extends Model
{
    protected $fillable=['post_id','media_asset_id','disk','path','mime','bytes','sha256','position'];
    protected $hidden=['disk','path','sha256'];
}
