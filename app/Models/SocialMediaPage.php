<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SocialMediaPage extends Model
{
    protected $fillable=['connected_by','provider','provider_page_id','name','access_token','refresh_token','expires_at','token_expiry_verified','verified_at','disconnected_at'];
    protected $hidden=['access_token','refresh_token'];
    protected function casts(): array
    {
        return ['access_token'=>'encrypted','refresh_token'=>'encrypted','expires_at'=>'datetime','token_expiry_verified'=>'boolean','verified_at'=>'datetime','disconnected_at'=>'datetime'];
    }
    public const MEMBER_PROVIDER='linkedin_member';

    public function providerLabel(): string
    {
        return match($this->provider){
            'facebook'=>'Facebook Page','linkedin'=>'LinkedIn Organization Page',
            self::MEMBER_PROVIDER=>'LinkedIn Profile',default=>'Unknown destination',
        };
    }
    public function iconProvider(): string
    {
        return $this->provider===self::MEMBER_PROVIDER?'linkedin':$this->provider;
    }
    // Organization destinations remain shared. Personal authorization is never shared.
    public function scopeVisibleTo(Builder $query,int $actor): Builder
    {
        return $query->where(fn($q)=>$q->whereIn('provider',['facebook','linkedin'])
            ->orWhere(fn($member)=>$member->where('provider',self::MEMBER_PROVIDER)->where('connected_by',$actor)));
    }
    public function scopeConnected(Builder $query): Builder
    {
        return $query->whereIn('provider',['facebook','linkedin',self::MEMBER_PROVIDER])->whereNotNull('verified_at')
            ->whereNotNull('access_token')->whereNull('disconnected_at')
            ->where(fn ($q)=>$q->whereNull('expires_at')->orWhere('expires_at','>',now()));
    }
}
