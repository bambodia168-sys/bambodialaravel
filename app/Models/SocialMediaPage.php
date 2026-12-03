<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SocialMediaPage extends Model
{
    protected $fillable=['connected_by','provider','provider_page_id','name','access_token','refresh_token','expires_at','verified_at','disconnected_at'];
    protected $hidden=['access_token','refresh_token'];
    protected function casts(): array
    {
        return ['access_token'=>'encrypted','refresh_token'=>'encrypted','expires_at'=>'datetime','verified_at'=>'datetime','disconnected_at'=>'datetime'];
    }
    public function scopeConnected(Builder $query): Builder
    {
        return $query->whereIn('provider',['facebook','linkedin'])->whereNotNull('verified_at')
            ->whereNotNull('access_token')->whereNull('disconnected_at')
            ->where(fn ($q)=>$q->whereNull('expires_at')->orWhere('expires_at','>',now()));
    }
}
