<?php
namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\{AuditEvent,MediaAsset,SocialMediaAttachment,SocialMediaPost};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class SocialMediaAttachmentController extends Controller
{
    private function enabled(): void {abort_unless(config('social_media.enabled')===true,404);}
    private function draft(SocialMediaPost $post,int $version): SocialMediaPost
    {
        $locked=SocialMediaPost::query()->lockForUpdate()->findOrFail($post->id);
        abort_unless($locked->status==='draft' && !$locked->publications()->exists() && $locked->version===$version,409,'Reopen the unchanged draft before editing media.');
        return $locked;
    }
    public function index(Request $request,SocialMediaPost $post)
    {
        $this->enabled();
        $filters=$request->validate(['q'=>'nullable|string|max:100','media_type'=>'nullable|in:photo,video']);
        $search=$filters['q']??'';$mediaType=$filters['media_type']??'';
        // Same admin visibility as Media Library; restrict publishing to approved assets.
        $assets=MediaAsset::query()->where('review_status','approved')->whereIn('mime_type',['image/jpeg','image/png','video/mp4'])
            ->when($mediaType==='photo',fn($q)=>$q->whereIn('mime_type',['image/jpeg','image/png']))
            ->when($mediaType==='video',fn($q)=>$q->where('mime_type','video/mp4'))
            ->when($search,fn($q)=>$q->where('original_name','like','%'.$search.'%'))->latest()->paginate(12)->withQueryString();
        $attachments=$post->attachments()->orderBy('position')->get();
        return view('dashboard.social-media.media',compact('post','assets','attachments','search','mediaType'));
    }
    private function invalid(string $message): never {throw ValidationException::withMessages(['media'=>$message]);}
    public function store(Request $request,SocialMediaPost $post)
    {
        $this->enabled();
        $max=max(1,min(512000,(int)config('social_media.video_max_kb',102400)));
        $data=$request->validate(['version'=>'required|integer|min:1','asset_id'=>'nullable|integer|min:1','upload'=>['nullable','file','max:'.$max]]);
        if(filled($data['asset_id']??null)===$request->hasFile('upload'))$this->invalid('Select one Media Library item or upload one file.');
        $temp=tmpfile();
        if(!is_resource($temp))abort(503,'Private media storage unavailable.');
        $path=null;
        try{
            $asset=null;
            if(isset($data['asset_id'])){
                $asset=MediaAsset::query()->where('review_status','approved')->whereIn('mime_type',['image/jpeg','image/png','video/mp4'])->findOrFail($data['asset_id']);
                $input=Storage::disk($asset->storage_disk?:'local')->readStream($asset->storage_path);
            }else{$input=fopen($request->file('upload')->getRealPath(),'rb');}
            if(!is_resource($input))$this->invalid('Media cannot be read.');
            try{$size=stream_copy_to_stream($input,$temp,$max*1024+1);}finally{fclose($input);}
            if(!$size||$size>$max*1024)$this->invalid('Media exceeds the upload limit.');
            $local=stream_get_meta_data($temp)['uri'];
            $mime=(new \finfo(FILEINFO_MIME_TYPE))->file($local);
            if(!in_array($mime,['image/jpeg','image/png','video/mp4'],true))$this->invalid('Use JPEG, PNG or MP4.');
            if($asset&&$asset->mime_type!==$mime)$this->invalid('Stored media type has changed.');
            if($mime!=='video/mp4'){
                $dimensions=@getimagesize($local);
                if($size>5*1024*1024||!$dimensions||$dimensions[0]<1||$dimensions[1]<1||$dimensions[0]>8192||$dimensions[1]>8192||$dimensions[0]*$dimensions[1]>36000000)$this->invalid('Photos must be valid JPEG or PNG, at most 5 MB and within image dimension limits.');
            }else{
                rewind($temp);$header=fread($temp,12);
                if(strlen($header)<12||substr($header,4,4)!=='ftyp')$this->invalid('Invalid MP4 container.');
            }
            $hash=hash_file('sha256',$local);
            $path='social-media/snapshots/'.Str::uuid();
            rewind($temp);
            if(!Storage::disk('local')->put($path,$temp,['visibility'=>'private']))abort(503,'Unable to save private media.');
            DB::transaction(function()use($request,$post,$data,$asset,$mime,$size,$hash,$path){
                $locked=$this->draft($post,(int)$data['version']);
                $items=$locked->attachments()->get();
                if($items->count()>=4||($mime==='video/mp4'&&$items->isNotEmpty())||$items->contains('mime','video/mp4'))$this->invalid('Use up to four photos or one video, not both.');
                if($asset&&!MediaAsset::query()->whereKey($asset->id)->where('review_status','approved')->lockForUpdate()->exists())$this->invalid('Media is no longer approved.');
                $locked->attachments()->create(['media_asset_id'=>$asset?->id,'disk'=>'local','path'=>$path,'mime'=>$mime,'bytes'=>$size,'sha256'=>$hash,'position'=>($items->max('position')??0)+1]);
                $locked->increment('version');
                AuditEvent::record('social_media.attachment.added',$request->user(),$request);
            });
        }catch(Throwable $e){
            if($path&&!SocialMediaAttachment::query()->where('path',$path)->exists())Storage::disk('local')->delete($path);
            throw $e;
        }finally{fclose($temp);}
        return redirect()->route($request->input('return_to')==='composer'?'dashboard.social-media.show':'dashboard.social-media.media.index',$post)->with('status','Media attached.');
    }
    public function preview(SocialMediaPost $post,SocialMediaAttachment $attachment)
    {
        $this->enabled();
        abort_unless($attachment->post_id===$post->id && $attachment->disk==='local' && str_starts_with($attachment->path,'social-media/snapshots/'),404);
        $disk=Storage::disk('local');
        abort_unless($disk->exists($attachment->path),404);
        // Local immutable snapshot, served through the authenticated route only.
        $file=$disk->path($attachment->path);
        abort_unless(filesize($file)===$attachment->bytes && hash_equals($attachment->sha256,hash_file('sha256',$file)),409,'Media integrity verification failed.');
        return response()->file($file,['Content-Type'=>$attachment->mime,'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff','Referrer-Policy'=>'no-referrer']);
    }
    public function destroy(Request $request,SocialMediaPost $post,SocialMediaAttachment $attachment)
    {
        $this->enabled();
        $version=(int)$request->validate(['version'=>'required|integer|min:1'])['version'];
        DB::transaction(function()use($request,$post,$attachment,$version){
            $locked=$this->draft($post,$version);
            $item=$locked->attachments()->whereKey($attachment->id)->firstOrFail();
            // Never delete shared originals or any snapshot referenced by another draft.
            $item->delete();
            $locked->increment('version');
            AuditEvent::record('social_media.attachment.removed',$request->user(),$request);
            // Retain the private snapshot; concurrent duplicate operations may reference it.
        });
        return back()->with('status','Attachment removed.');
    }
}
