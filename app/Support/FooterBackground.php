<?php

namespace App\Support;

use App\Models\MediaAsset;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class FooterBackground
{
    public const THEMES=['light','dark'];
    public const PRESETS=[
        'royal'=>['Royal Blue & Gold',['#142d58','#101f39','#0a1426'],['#101d35','#0a1426','#080f20']],
        'pearl'=>['Pearl White & Champagne',['#e5ecf7','#fafbfd','#f4e8d1'],['#302b22','#222732','#171e2c']],
        'emerald'=>['Emerald & Midnight Navy',['#103b42','#112d3c','#0a172a'],['#102d33','#102331','#081523']],
        'slate'=>['Platinum Slate',['#344155','#253245','#141c2a'],['#283342','#1c2635','#101722']],
        'gold'=>['Imperial Gold',['#533b20','#35291f','#1d1920'],['#3f2e20','#29221e','#16151c']],
        'blue'=>['Digital Blue',['#193b69','#17345b','#122846'],['#10294f','#10213e','#0a1529']],
    ];
    public const EFFECTS=['khmer'=>'Khmer Kbach ornament','angkor'=>'Angkor Wat silhouette','digital'=>'Digital heritage texture'];
    public function label(string $preset,string $theme): string {
        return $preset==='royal'&&$theme==='dark'?'Deep Midnight & Gold':self::PRESETS[$preset][0];
    }
    public const POSITIONS=['center','left','right','top','bottom','top left','top right','bottom left','bottom right'];

    public function defaults(string $theme): array
    {
        return ['type'=>'preset','preset'=>'royal',
            'color1'=>'#142d58','color2'=>'#0a1426',
            'angle'=>135,'desktop_id'=>null,'mobile_id'=>null,'desktop_position'=>'center','mobile_position'=>'center',
            'overlay_color'=>$theme==='dark'?'#091530':'#ffffff','overlay_opacity'=>0,'animate'=>false,'effects_enabled'=>false,'effect_style'=>'khmer'];
    }

    public function key(string $theme,string $stage): string
    {
        if(!in_array($theme,self::THEMES,true)||!in_array($stage,['draft','live'],true))throw new \InvalidArgumentException('Unknown footer setting.');
        return 'appearance.footer_background.'.$theme.'.'.$stage;
    }

    public function clean(array $input,string $theme): array
    {
        $v=Validator::make($input,[
            'type'=>'required|in:preset,solid,gradient,image',
            'preset'=>'required|in:'.implode(',',array_keys(self::PRESETS)),
            'color1'=>['required','regex:/\A#[0-9a-fA-F]{6}\z/'],
            'color2'=>['required','regex:/\A#[0-9a-fA-F]{6}\z/'],
            'angle'=>'required|integer|min:0|max:360',
            'desktop_id'=>'nullable|integer|min:1',
            'mobile_id'=>'nullable|integer|min:1',
            'desktop_position'=>['required',\Illuminate\Validation\Rule::in(self::POSITIONS)],
            'mobile_position'=>['required',\Illuminate\Validation\Rule::in(self::POSITIONS)],
            'overlay_color'=>['required','regex:/\A#[0-9a-fA-F]{6}\z/'],
            'overlay_opacity'=>'required|integer|min:0|max:85',
            'animate'=>'required|boolean',
            'effects_enabled'=>'sometimes|boolean',
            'effect_style'=>'sometimes|in:'.implode(',',array_keys(self::EFFECTS)),
        ])->validate();
        foreach(['color1','color2','overlay_color'] as $field)$v[$field]=strtolower($v[$field]);
        foreach(['angle','overlay_opacity'] as $field)$v[$field]=(int)$v[$field];
        foreach(['desktop_id','mobile_id'] as $field)$v[$field]=isset($v[$field])?(int)$v[$field]:null;
        $v['animate']=(bool)$v['animate'];
        $v['effects_enabled']=(bool)($v['effects_enabled']??false);
        if($v['type']!=='image'){$v['desktop_id']=null;$v['mobile_id']=null;}
        elseif(!$v['desktop_id'])throw ValidationException::withMessages(['desktop_id'=>'Choose a desktop background from Media Library.']);
        return array_replace($this->defaults($theme),$v);
    }

    public function live(string $theme): ?array {
        return $this->stored($theme,'live');
    }
    public function read(string $theme,string $stage): array {
        return $this->stored($theme,$stage)??($stage==='draft'?$this->live($theme):null)??$this->defaults($theme);
    }
    private function stored(string $theme,string $stage): ?array {
        $raw=SiteSetting::query()->whereKey($this->key($theme,$stage))->value('value');
        if(!$raw)return null;
        try {
            $data=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
            $clean=$this->clean($data,$theme);
            foreach(['desktop','mobile'] as $device){
                $hash=$data[$device.'_hash']??null;
                if($clean['type']==='image'&&is_string($hash)&&preg_match('/\A[a-f0-9]{64}\z/',$hash))$clean[$device.'_hash']=$hash;
            }
            if($stage==='live'&&$clean['type']==='image'&&!isset($clean['desktop_hash']))return null;
            return $clean;
        }catch(\JsonException|ValidationException|\TypeError){return null;}
    }
    public function tone(array $s,string $theme): string {
        if($s['type']==='preset')return $s['preset']==='pearl'&&$theme==='light'?'dark':'light';
        if($s['type']==='solid'){
            $rgb=array_map(fn($i)=>hexdec(substr($s['color1'],$i,2))/255,[1,3,5]);
            $v=array_map(fn($x)=>$x<=.04045?$x/12.92:(($x+.055)/1.055)**2.4,$rgb);
            return .2126*$v[0]+.7152*$v[1]+.0722*$v[2]>.179?'dark':'light';
        }
        return $theme==='light'?'dark':'light';
    }
    public function liveLabel(string $theme): string {
        $s=$this->live($theme);
        return !$s?'Existing footer':($s['type']==='preset'?$this->label($s['preset'],$theme):ucfirst($s['type']==='image'?'WebP image':$s['type']));
    }

    public function revision(array $settings): string
    {
        return hash('sha256',json_encode($settings,JSON_THROW_ON_ERROR));
    }

    public function library()
    {
        // Only site administrators' own site-managed images are selectable. A
        // marketplace seller's private upload is not a site background candidate.
        return MediaAsset::query()->whereHas('owner',fn($q)=>$q->whereIn('role',['admin','super_admin']))
            ->whereIn('mime_type',['image/jpeg','image/png','image/webp'])
            ->whereIn('review_status',['pending','approved'])->whereIn('rights_basis',['owned','licensed'])
            ->whereNotNull('rights_holder')->where('bytes','<=',4*1024*1024);
    }

    public function validateSources(array $settings): void
    {
        foreach(['desktop_id','mobile_id'] as $field){
            if($settings[$field]!==null&&!$this->library()->whereKey($settings[$field])->exists())
                throw ValidationException::withMessages([$field=>'Choose an eligible site-managed Media Library image.']);
        }
    }

    public function snapshot(int $id,string $device): string
    {
        $asset=$this->library()->find($id);
        $bad=fn()=>ValidationException::withMessages(['desktop_id'=>'The selected image could not be optimized safely. Check Media Library or choose another image.']);
        if(!$asset||!function_exists('imagewebp')||!in_array($asset->storage_disk?:'local',['local','r2'],true))throw $bad();
        try {
            $stream=Storage::disk($asset->storage_disk?:'local')->readStream($asset->storage_path);
            if(!is_resource($stream))throw $bad();
            try{$bytes=stream_get_contents($stream,4*1024*1024+1);}finally{fclose($stream);}
            if(!is_string($bytes)||strlen($bytes)>4*1024*1024)throw $bad();
            $info=@getimagesizefromstring($bytes);
            if(!$info||$info['mime']!==$asset->mime_type||$info[0]<1||$info[1]<1||$info[0]*$info[1]>12000000)throw $bad();
            $source=@imagecreatefromstring($bytes);
            if(!$source)throw $bad();
            try {
                [$maxW,$maxH]=$device==='mobile'?[1080,1350]:[2560,1440];
                $scale=min(1,$maxW/$info[0],$maxH/$info[1]);
                $w=max(1,(int)floor($info[0]*$scale));$h=max(1,(int)floor($info[1]*$scale));
                $image=imagecreatetruecolor($w,$h);
                if(!$image)throw $bad();
                try {
                    imagefill($image,0,0,imagecolorallocate($image,255,255,255));
                    imagecopyresampled($image,$source,0,0,0,0,$w,$h,$info[0],$info[1]);
                    $webp=null;
                    foreach([82,74,65,55,45] as $quality){
                        ob_start();
                        try{$ok=imagewebp($image,null,$quality);}finally{$result=ob_get_clean();}
                        if($ok&&is_string($result)&&strlen($result)<=300*1024&&(@getimagesizefromstring($result)['mime']??null)==='image/webp'){$webp=$result;break;}
                    }
                    if($webp===null)throw $bad();
                    $hash=hash('sha256',$webp);
                    if(!Storage::disk('local')->put($this->snapshotPath($hash),$webp))throw $bad();
                    return $hash;
                }finally{imagedestroy($image);}
            }finally{imagedestroy($source);}
        }catch(ValidationException $e){throw $e;}catch(\Throwable){throw $bad();}
    }

    public function snapshotPath(string $hash): string
    {
        if(!preg_match('/\A[a-f0-9]{64}\z/',$hash))throw new \InvalidArgumentException('Invalid footer snapshot.');
        return 'site-footer-backgrounds/'.$hash.'.webp';
    }

    public function publishable(array $settings): array
    {
        unset($settings['desktop_hash'],$settings['mobile_hash']);
        $this->validateSources($settings);
        if($settings['type']==='image'){
            $settings['desktop_hash']=$this->snapshot($settings['desktop_id'],'desktop');
            if($settings['mobile_id'])$settings['mobile_hash']=$this->snapshot($settings['mobile_id'],'mobile');
        }
        return $settings;
    }

    public function gradient(array $settings,string $theme): string
    {
        if($settings['type']==='preset'){
            $colors=self::PRESETS[$settings['preset']][$theme==='dark'?2:1];
            return 'linear-gradient(135deg,'.implode(',',$colors).')';
        }
        if($settings['type']==='gradient')return 'linear-gradient('.$settings['angle'].'deg,'.$settings['color1'].','.$settings['color2'].')';
        if($settings['type']==='solid')return 'linear-gradient('.$settings['color1'].','.$settings['color1'].')';
        return $theme==='dark'?'linear-gradient(#101d35,#080f20)':'linear-gradient(#e5ecf7,#fafbfd)';
    }

    public function imageUrl(array $settings,string $theme,string $device): ?string
    {
        $hash=$settings[$device.'_hash']??null;
        return $settings['type']==='image'&&$hash?route('site.footer.background',['theme'=>$theme,'device'=>$device,'hash'=>$hash],false):null;
    }
}
