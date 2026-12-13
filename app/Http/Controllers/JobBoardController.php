<?php

namespace App\Http\Controllers;

use App\Support\BuilderContent;
use App\Support\BuilderGallery;
use App\Support\BuilderSubmissionTerms;
use App\Support\SubmissionNotifications;
use App\Support\BuilderFeaturedMedia;
use App\Support\BambodiaTaxonomy;
use App\Support\MarketplaceLifecycle;
use App\Models\AuditEvent;
use App\Models\AccountNotification;
use App\Support\CollaborationEmails;
use App\Models\FreelancerResume;
use App\Models\JobProposal;
use App\Models\MarketplaceJob;
use App\Models\SavedJob;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class JobBoardController extends Controller
{
    public function index(Request $request): View
    {
        $search = mb_substr(trim((string)$request->query('q','')),0,120);
        $category=(string)$request->query('category','');
        $categoryChoices = BambodiaTaxonomy::jobFilterChoices();
        if ($category !== '' && ! array_key_exists($category, $categoryChoices)) {
            abort_unless(MarketplaceJob::query()->where('status', 'published')->where('category', $category)->exists(), 404);
            $categoryChoices[$category] = BambodiaTaxonomy::jobLabel($category);
        }
        $client = $request->query('client', '');
        abort_unless(is_string($client) && ($client === '' || preg_match('/^[0-9]{8}$/D', $client) === 1), 404);
        $publisher = $client === '' ? null : User::query()->where('public_id', $client)
            ->whereIn('id', MarketplaceJob::query()->where('status', 'published')->select('client_id'))
            ->firstOrFail(['id', 'public_id', 'name']);
        $sort=(string)$request->query('sort','recent');
        abort_unless(in_array($sort,['recent','budget_low','budget_high'],true),404);
        $jobs = MarketplaceJob::query()->with(['client:id,name,public_id', 'client.creatorProfile:user_id,is_public', 'client.userProfile:user_id,avatar_path', 'featuredAsset'])->withCount('proposals')
            ->where('status','published')
            ->when($publisher, fn ($q, $publisher) => $q->where('client_id', $publisher->id))
            ->when($category!=='',fn($q)=>$q->where('category',$category))
            ->when($search !== '', fn($q)=>$q->where(function($query)use($search){
                $query->where('title','like','%'.$search.'%')->orWhere('description','like','%'.$search.'%');
            }))
            ->when($sort==='budget_low'||$sort==='budget_high',fn($q)=>$q
                ->orderByRaw('CASE WHEN budget IS NULL THEN 1 ELSE 0 END')
                ->orderBy('budget',$sort==='budget_low'?'asc':'desc'))
            ->when($sort==='recent',fn($q)=>$q->orderByDesc('created_at'))
            ->orderByDesc('id')->paginate(10)->withQueryString();
        $savedJobIds=$request->user()
            ? SavedJob::query()->where('user_id',$request->user()->id)
                ->whereIn('marketplace_job_id',$jobs->pluck('id'))
                ->pluck('marketplace_job_id')->map(fn($id)=>(int)$id)->all()
            : [];
        return view('jobs.index',compact('jobs','search','category','categoryChoices','sort','savedJobIds','publisher'));
    }

    public function show(Request $request, string $job): View
    {
        abort_unless(preg_match('/^(\d{9})-([a-z0-9-]+)$/D', $job, $match)===1,404);
        $listing = MarketplaceJob::query()->with(['client:id,name,public_id', 'client.creatorProfile:user_id,is_public', 'client.userProfile:user_id,avatar_path', 'featuredAsset'])
            ->where('public_id',$match[1])->where('slug',$match[2])->where('status','published')->firstOrFail();
        $applied = $request->user()
            ? JobProposal::query()->where('marketplace_job_id',$listing->id)->where('freelancer_id',$request->user()->id)->exists()
            : false;
        $isSaved=$request->user()
            ? SavedJob::query()->where('user_id',$request->user()->id)
                ->where('marketplace_job_id',$listing->id)->exists()
            : false;
        $screenshots = BuilderGallery::attachedImages($listing->gallery_media_ids);
        $relatedJobs=MarketplaceJob::query()
            ->where('status','published')
            ->whereKeyNot($listing->id)
            ->where('category',$listing->category)
            ->with(['client:id,name,public_id','featuredAsset'])
            ->orderByDesc('created_at')->orderByDesc('id')->limit(8)->get();
        $savedRelatedJobIds = $request->user() && $relatedJobs->isNotEmpty()
            ? SavedJob::query()->where('user_id', $request->user()->id)
                ->whereIn('marketplace_job_id', $relatedJobs->modelKeys())
                ->pluck('marketplace_job_id')->map(fn ($id) => (int) $id)->all()
            : [];
        $jobSections=[
            ['id'=>'overview','label'=>'Overview'],
            ['id'=>'requirements','label'=>'How proposals work'],
            ...(!str_starts_with($listing->title,'[LAYOUT TEST] ')
                && $request->user()?->role === 'freelancer'
                ? [['id'=>'apply','label'=>'Apply']] : []),
            ['id'=>'client','label'=>'Client'],
            ...($relatedJobs->isNotEmpty() ? [['id'=>'related','label'=>'Related']] : []),
        ];
        return view('jobs.show',[
            'job'=>$listing,'applied'=>$applied,'isSaved'=>$isSaved,
            'screenshots'=>$screenshots,'jobSections'=>$jobSections,
            'relatedJobs'=>$relatedJobs,
            'savedRelatedJobIds'=>$savedRelatedJobIds,
        ]);
    }

    public function mine(Request $request): View
    {
        abort_unless(in_array($request->user()->role,['customer','subscriber','super_admin'],true),403);
        $archived = $request->query('status') === 'archived';
        $jobs = MarketplaceJob::query()->where('client_id', $request->user()->id)
            ->where('status', '!=', 'deleted')->where('status', $archived ? '=' : '!=', 'archived')
            ->withCount('proposals')->latest()->paginate(10)->withQueryString();
        return view('jobs.mine', compact('jobs', 'archived'));
    }

    public function changeStatus(Request $request, MarketplaceJob $job): RedirectResponse
    {
        abort_unless(in_array($request->user()->role, ['customer', 'subscriber', 'super_admin'], true), 403);
        $data = $request->validate([
            'status' => ['required', Rule::in(['draft', 'archived', 'deleted'])],
            'expected_status' => ['required', 'string', 'max:20'],
        ]);
        $target = $data['status'];

        DB::transaction(function () use ($request, $job, $target, $data): void {
            $locked = MarketplaceJob::query()->whereKey($job->id)
                ->where('client_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === $target) {
                return;
            }
            abort_unless($locked->status === $data['expected_status'], 409, 'This job changed. Reopen Job Manager and retry.');
            MarketplaceLifecycle::assertAvailable($locked, $target);
            $locked->update([
                'status' => $target, 'reviewed_by' => null, 'reviewed_at' => null,
                'closed_at' => $target === 'draft' ? null : now(),
            ]);
            AuditEvent::record('job.owner.'.$target, $request->user(), $request);
        }, 3);

        return match ($target) {
            'draft' => redirect('/builder?='.$job->public_id)->with('status', 'Job moved to draft.'),
            'archived' => redirect()->route('jobs.mine', ['status' => 'archived'])->with('status', 'Job archived.'),
            'deleted' => redirect()->route('jobs.mine')->with('status', 'Job deleted.'),
        };
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(in_array($request->user()->role,['customer','subscriber','super_admin'],true),403);
        $termsHash = BuilderSubmissionTerms::requireAcceptance($request);
        BuilderContent::prepare($request);
        $data=$request->validate([
            'title'=>['required','string','min:8','max:180'],
            'description'=>['required','string','min:70','max:10000'],
            ...BuilderFeaturedMedia::rules(),
            ...BuilderGallery::rules(),
            'description_html'=>['nullable','string','max:60000'],
            'category'=>['required',Rule::in(array_keys(BambodiaTaxonomy::jobChoices()))],
            'budget'=>['nullable','numeric','min:0','max:9999999999.99'],
        ]);
        BuilderFeaturedMedia::check($data,(int)$request->user()->id);
        BuilderGallery::check($data, $request);
        $job = DB::transaction(function () use ($data, $request, $termsHash) {
            $job = MarketplaceJob::query()->create([...$data, 'client_id'=>$request->user()->id,'currency'=>'USD','status'=>'pending']);
            BuilderSubmissionTerms::record($termsHash, (int)$request->user()->id, 'job', (int)$job->id);
            AuditEvent::record('job.submitted',$request->user(),$request);
            SubmissionNotifications::send($job);

            return $job;
        });
        if ($request->boolean('builder_mode')) {
            return redirect('/builder?='.$job->public_id)->with('status', 'Job submitted for administrator review.');
        }
        return back()->with('status','Job submitted for administrator review.');
    }

    public function close(Request $request, MarketplaceJob $job): RedirectResponse
    {
        abort_unless((int)$job->client_id === (int)$request->user()->id,404);
        DB::transaction(function()use($job,$request){
            $locked=MarketplaceJob::query()->lockForUpdate()->findOrFail($job->id);
            abort_unless((int) $locked->client_id === (int) $request->user()->id, 404);
            abort_unless(in_array($locked->status,['published','pending'],true),409);
            $locked->update(['status'=>'closed','closed_at'=>now()]);
            AuditEvent::record('job.closed',$request->user(),$request);
        });
        return back()->with('status','Job closed; new proposals are disabled.');
    }

    public function proposals(Request $request, MarketplaceJob $job): View
    {
        abort_unless((int)$job->client_id === (int)$request->user()->id,404);
        $proposals=JobProposal::query()->where('marketplace_job_id',$job->id)
            ->with('freelancer.resume')->latest()->paginate(10);
        return view('jobs.proposals',compact('job','proposals'));
    }

    public function applied(Request $request): View
    {
        abort_unless($request->user()->role === 'freelancer',403);
        $proposals=JobProposal::query()->where('freelancer_id',$request->user()->id)
            ->with('job:id,public_id,slug,title,status')->latest()->paginate(10);
        return view('jobs.applied',compact('proposals'));
    }

    public function apply(Request $request, MarketplaceJob $job): RedirectResponse
    {
        abort_unless($request->user()->role === 'freelancer',403);
        $values=$request->validate([
            'cover_message'=>['required','string','min:50','max:5000'],
            'proposed_budget'=>['nullable','numeric','min:0','max:9999999999.99'],
        ]);
        $resume=FreelancerResume::query()->where('user_id',$request->user()->id)->first();
        abort_unless($resume && $resume->is_visible,403,'Publish your professional resume before submitting proposals.');

        DB::transaction(function()use($job,$request,$values){
            $locked=MarketplaceJob::query()->lockForUpdate()->findOrFail($job->id);
            abort_if(str_starts_with($locked->title,'[LAYOUT TEST] '),409,'Layout preview only; applications are disabled.');
            abort_unless($locked->status==='published' && (int)$locked->client_id !== (int)$request->user()->id,409);
            abort_if(JobProposal::query()->where('marketplace_job_id',$locked->id)
                ->where('freelancer_id',$request->user()->id)->exists(),409,'Already applied to this job.');
            $proposal = JobProposal::query()->create([...$values,'marketplace_job_id'=>$locked->id,
                'freelancer_id'=>$request->user()->id,'status'=>'submitted']);
            AccountNotification::deliver(
                (int)$locked->client_id,'job.proposal.received','New job application',
                'A freelancer submitted a proposal for your job.','/my-jobs/'.$locked->id.'/proposals'
            );
            AuditEvent::record('job.proposal.submitted',$request->user(),$request);
            CollaborationEmails::proposalSubmitted($proposal);
        });
        return back()->with('status','Your proposal was submitted to the job owner.');
    }

    public function decide(Request $request, JobProposal $proposal): RedirectResponse
    {
        $data=$request->validate(['decision'=>['required',Rule::in(['shortlisted','declined'])]]);
        DB::transaction(function()use($proposal,$request,$data){
            $locked=JobProposal::query()->lockForUpdate()->findOrFail($proposal->id);
            $job=MarketplaceJob::query()->findOrFail($locked->marketplace_job_id);
            abort_unless((int)$job->client_id === (int)$request->user()->id,404);
            abort_unless($locked->status==='submitted',409);
            $locked->update(['status'=>$data['decision'],'responded_at'=>now()]);
            AccountNotification::deliver(
                (int)$locked->freelancer_id,'job.proposal.decision','Job application reviewed',
                'The client has '.($data['decision']==='shortlisted'?'shortlisted':'declined').' your proposal.',
                '/my-proposals', CollaborationEmails::select('job.proposal.'.$locked->status), ['source_id'=>(int)$locked->id]
            );
            AuditEvent::record('job.proposal.reviewed',$request->user(),$request);
        });
        return back()->with('status','Proposal decision recorded. No contract or payment was created.');
    }
}
