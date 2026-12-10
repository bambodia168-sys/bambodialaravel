<?php

namespace App\Support;

use App\Models\MediaAsset;
use App\Models\SiteSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class HomepageCampaign
{
    public const LAYOUTS=['split'=>'Text left, video right','reverse'=>'Video left, text right','full'=>'Full-width cinematic video','center'=>'Centered introduction and video'];
    public const PALETTES=['pearl'=>'Pearl White & Champagne','midnight'=>'Midnight Navy','royal'=>'Royal Blue & Gold','slate'=>'Platinum Slate','emerald'=>'Emerald & Midnight Navy'];
    public const LABELS=['guest_primary'=>'Join Bambodia','guest_secondary'=>'Sign In','member_primary'=>'My Account','member_secondary'=>'Find Jobs'];
    public const DEFAULT_IDS=['135677558','229852800'];

    public function key(string $stage): string
    {
        if(!in_array($stage,['draft','live'],true))throw new \InvalidArgumentException('Unknown campaign stage.');
        return 'appearance.homepage_campaign.'.$stage;
    }

    public function defaults(): array
    {
        return array_merge([
            'enabled'=>true,'kicker'=>'Discover Bambodia',
            'headline'=>"Your ambition.\nYour opportunity.\nYour Bambodia.",
            'description'=>"Discover Cambodia's digital marketplace, connecting creators, freelancers, professionals and businesses in one place.",
            'layout'=>'split','light_palette'=>'pearl','dark_palette'=>'midnight',
            'player'=>'bambo','video_ids'=>self::DEFAULT_IDS,
            'autoplay'=>true,'continuous'=>true,'repeat'=>true,'muted'=>true,
        ],self::LABELS);
    }

    public function clean(array $input): array
    {
        $rules=[
            'enabled'=>'required|boolean','kicker'=>'required|string|max:60',
            'headline'=>'required|string|max:180','description'=>'required|string|max:600',
            'layout'=>'required|in:'.implode(',',array_keys(self::LAYOUTS)),
            'light_palette'=>'required|in:'.implode(',',array_keys(self::PALETTES)),
            'dark_palette'=>'required|in:'.implode(',',array_keys(self::PALETTES)),
            'player'=>'required|in:'.implode(',',array_keys(VideoPlayerSettings::TYPES)),
            'video_ids'=>'nullable|array|max:6','video_ids.*'=>['nullable','regex:/\A[0-9]{9}\z/'],
            'autoplay'=>'required|boolean','continuous'=>'required|boolean','repeat'=>'required|boolean','muted'=>'required|boolean',
        ];
        foreach(self::LABELS as $key=>$label)$rules[$key]='required|string|max:45';
        $v=Validator::make($input,$rules)->validate();
        $v['video_ids']=array_values(array_map('strval',array_filter($v['video_ids']??[],fn($x)=>$x!==null&&$x!=='')));
        if(count($v['video_ids'])!==count(array_unique($v['video_ids'])))throw ValidationException::withMessages(['video_ids'=>'Each video may appear only once.']);
        foreach(['enabled','autoplay','continuous','repeat','muted'] as $key)$v[$key]=(bool)$v[$key];
        if($v['enabled']&&!$v['video_ids'])throw ValidationException::withMessages(['video_ids'=>'Select at least one campaign video.']);
        return $v;
    }

    private function stored(string $stage): ?array
    {
        $raw=SiteSetting::query()->whereKey($this->key($stage))->value('value');
        if(!$raw)return null;
        try{return $this->clean(json_decode($raw,true,512,JSON_THROW_ON_ERROR));}
        catch(\JsonException|ValidationException|\TypeError){return null;}
    }

    public function draft(): array
    {
        return $this->stored('draft')??$this->stored('live')??$this->defaults();
    }

    public function live(): ?array
    {
        return $this->stored('live');
    }

    public function library()
    {
        return MediaAsset::query()->whereHas('owner',fn($q)=>$q->whereIn('role',['admin','super_admin']))
            ->whereIn('mime_type',['video/mp4','video/webm'])
            ->whereIn('review_status',['pending','approved'])->whereIn('rights_basis',['owned','licensed'])
            ->whereNotNull('rights_holder')->where('rights_holder','<>','')
            ->where(fn($q)=>$q->whereNull('storage_disk')->orWhereIn('storage_disk',['local','r2']))
            ->where('bytes','>',0)->where('bytes','<=',20*1024*1024);
    }

    public function orderedAssets(array $ids): Collection
    {
        $assets=$this->library()->whereIn('public_id',$ids)->get()->keyBy('public_id');
        return collect($ids)->map(fn($id)=>$assets->get($id))->filter()->values();
    }

    public function validatePublication(array $settings): void
    {
        if($settings['enabled']&&$this->orderedAssets($settings['video_ids'])->count()!==count($settings['video_ids'])){
            throw ValidationException::withMessages(['video_ids'=>'Choose eligible, site-managed Media Library videos with public-use rights.']);
        }
    }

    // Fail closed: only a complete, explicitly published eligible playlist replaces the legacy sections.
    public function published(): ?array
    {
        $settings=$this->live();
        if(!$settings||!$settings['enabled'])return null;
        $assets=$this->orderedAssets($settings['video_ids']);
        if($assets->count()!==count($settings['video_ids']))return null;
        return ['settings'=>$settings,'assets'=>$assets];
    }

    public function status(): string
    {
        return $this->published()?'Campaign live':'Existing homepage sections';
    }
}
