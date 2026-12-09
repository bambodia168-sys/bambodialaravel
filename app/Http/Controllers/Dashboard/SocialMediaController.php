<?php
namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\{AuditEvent,MediaAsset,SocialMediaAttachment,SocialMediaPage,SocialMediaPost};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SocialMediaController extends Controller
{
    private function enabled(): void
    {
        abort_unless(config('social_media.enabled')===true,404);
    }
    private function connected()
    {
        return SocialMediaPage::connected()->visibleTo(auth()->id())->select(['id','name','provider','expires_at','verified_at','connected_by'])->orderBy('name')->get();
    }
    public function overview()
    {
        $this->enabled();
        $counts=SocialMediaPost::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total','status');
        $posts=SocialMediaPost::query()->withMin(['publications as next_scheduled_at'=>fn($q)=>$q->where('status','scheduled')->where('mode','scheduled')],'scheduled_at')->latest()->limit(8)->get();
        $pages=$this->connected();
        return view('dashboard.social-media.overview',compact('counts','posts','pages'));
    }
    public function create(Request $request, \App\Support\SocialMedia\ListingContent $catalog)
    {
        $this->enabled();
        $data=$request->validate(['listing_type'=>'nullable|in:product,project,freelance,service,job','listing_id'=>'nullable|regex:/^[0-9]{9}$/D']);
        $listing=null;
        if(isset($data['listing_type'])||isset($data['listing_id'])){
            abort_unless(isset($data['listing_type'],$data['listing_id']),422);
            $listing=$catalog->find($data['listing_type'],$data['listing_id']);
        }
        return view('dashboard.social-media.compose',['post'=>null,'pages'=>$this->connected(),'listing'=>$listing,'initialBody'=>$listing['composer_body']??'']);
    }
    public function index(Request $request)
    {
        $this->enabled();
        $filters=$request->validate(['status'=>['nullable',Rule::in(array_keys(SocialMediaPost::STATUSES))],'q'=>['nullable','string','max:100']]);
        $posts=SocialMediaPost::query()->withMin(['publications as next_scheduled_at'=>fn($q)=>$q->where('status','scheduled')->where('mode','scheduled')],'scheduled_at')->when($filters['status']??null,fn($q,$status)=>$q->where('status',$status))
            ->when($filters['q']??null,fn($q,$search)=>$q->where('body','like','%'.$search.'%'))
            ->latest()->paginate(15)->withQueryString();
        return view('dashboard.social-media.posts',compact('posts','filters'));
    }
    public function pages()
    {
        $this->enabled();
        $pages=SocialMediaPage::visibleTo(auth()->id())->select(['id','name','provider','provider_page_id','expires_at','token_expiry_verified','verified_at','disconnected_at','connected_by'])->orderBy('name')->paginate(20);
        return view('dashboard.social-media.pages',compact('pages'));
    }
    public function show(Request $request,SocialMediaPost $post)
    {
        $this->enabled();
        return view('dashboard.social-media.compose',['post'=>$post,'pages'=>$this->connected(),'attachments'=>$post->attachments()->orderBy('position')->get()]);
    }
    public function preview(SocialMediaPost $post)
    {
        $this->enabled();
        $pages=SocialMediaPage::visibleTo(auth()->id())->whereIn('id',$post->page_ids??[])->select(['id','name','provider','verified_at','expires_at','disconnected_at'])->get();
        $attachments=$post->attachments()->orderBy('position')->get();
        $fingerprint=app(\App\Support\SocialMedia\PublicationBatch::class)->fingerprint($post);
        $publications=$post->publications()->whereHas('page',fn($query)=>$query->visibleTo(auth()->id()))->with('page:id,name,provider')->get();
        return view('dashboard.social-media.preview',compact('post','pages','attachments','fingerprint','publications'));
    }
    private function data(Request $request, string $intent, ?SocialMediaPost $previous=null): array
    {
        $data=$request->validate(['body'=>['required','string','max:3000'],'page_ids'=>['nullable','array','max:30'],'page_ids.*'=>['integer','distinct','min:1'],'shorten_urls'=>['sometimes','boolean']]);
        $body=trim($data['body']);
        if($body==='')throw ValidationException::withMessages(['body'=>'Write post content.']);
        $ids=array_map('intval',$data['page_ids']??[]);
        sort($ids);
        if(SocialMediaPage::connected()->visibleTo($request->user()->id)->whereIn('id',$ids)->lockForUpdate()->get(['id'])->count()!==count($ids)){
            throw ValidationException::withMessages(['page_ids'=>'Select currently connected Pages only.']);
        }
        return ['body'=>$body,'page_ids'=>$ids]+app(\App\Support\SocialMedia\PostLinkShortener::class)
            ->draftAttributes($request->user(),$body,$previous,isset($data['shorten_urls'])?(bool)$data['shorten_urls']:null,$intent);
    }
    public function store(Request $request)
    {
        $this->enabled();
        $intent=$request->validate(['intent'=>'nullable|in:save,review,media,shorten,original'])['intent']??'save';
        $media=app(\App\Support\SocialMedia\ListingDraftAttachment::class);
        $key=$media->key($request);
        $post=$media->transaction(function() use($request,$intent,$media,$key){
            $post=SocialMediaPost::create($this->data($request,$intent)+['created_by'=>$request->user()->id,'status'=>'draft','version'=>1]);
            $media->attach($post,$key,$request);
            AuditEvent::record('social_media.draft.created',$request->user(),$request);
            return $post;
        });
        $route=match($intent){'review'=>'dashboard.social-media.preview','media'=>'dashboard.social-media.media.index',default=>'dashboard.social-media.show'};
        return redirect()->route($route,$post)->with('status','Draft saved.');
    }
    public function update(Request $request,SocialMediaPost $post)
    {
        $this->enabled();
        $intent=$request->validate(['intent'=>'nullable|in:save,review,media,shorten,original'])['intent']??'save';
        $version=$request->validate(['version'=>'required|integer|min:1'])['version'];
        $media=app(\App\Support\SocialMedia\ListingDraftAttachment::class);
        $key=$media->key($request);
        $media->transaction(function() use($request,$post,$version,$intent,$media,$key){
            $locked=SocialMediaPost::query()->lockForUpdate()->findOrFail($post->id);
            abort_unless($locked->status==='draft' && !$locked->publications()->exists() && $locked->version===(int)$version,409,'Draft changed. Reopen it before editing.');
            $locked->update($this->data($request,$intent,$locked)+['version'=>$locked->version+1]);
            $media->attach($locked,$key,$request);
            AuditEvent::record('social_media.draft.updated',$request->user(),$request);
        });
        if(in_array($intent,['review','media'],true))return redirect()->route($intent==='review'?'dashboard.social-media.preview':'dashboard.social-media.media.index',$post)->with('status','Draft updated.');
        return back()->with('status','Draft updated.');
    }
    public function duplicate(Request $request,SocialMediaPost $post)
    {
        $this->enabled();
        $copy=DB::transaction(function() use($request,$post){
            $source=SocialMediaPost::query()->lockForUpdate()->findOrFail($post->id);

            $ids=SocialMediaPage::connected()->visibleTo($request->user()->id)->whereIn('id',$source->page_ids??[])->pluck('id')->map(fn($id)=>(int)$id)->all();
            $copy=SocialMediaPost::create(['body'=>$source->body,'page_ids'=>$ids,'created_by'=>$request->user()->id,'version'=>1,'status'=>'draft']);
            foreach($source->attachments()->get() as $attachment){
                $copy->attachments()->create($attachment->only(['media_asset_id','disk','path','mime','bytes','sha256','position']));
            }
            AuditEvent::record('social_media.draft.duplicated',$request->user(),$request);
            return $copy;
        });
        return redirect()->route('dashboard.social-media.show',$copy)->with('status','Independent draft created.');
    }
    public function destroy(Request $request,SocialMediaPost $post)
    {
        $this->enabled();
        $version=$request->validate(['version'=>'required|integer|min:1'])['version'];
        DB::transaction(function() use($request,$post,$version){
            $locked=SocialMediaPost::query()->lockForUpdate()->findOrFail($post->id);
            abort_unless($locked->status==='draft' && !$locked->publications()->exists() && $locked->version===(int)$version,409,'Only unchanged unpublished drafts can be deleted.');
            $locked->attachments()->delete();
            $locked->delete();
            // Private snapshots are retained for a reference-safe maintenance policy.
            AuditEvent::record('social_media.draft.deleted',$request->user(),$request);
        });
        return redirect()->route('dashboard.social-media.posts')->with('status','Draft deleted.');
    }
}
