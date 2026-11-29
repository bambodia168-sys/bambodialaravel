<?php

namespace App\Http\Controllers;

use App\Models\MarketplaceInvoice;
use App\Policies\MarketplaceInvoicePolicy;
use App\Support\Invoices\InvoiceDraftService;
use App\Support\Invoices\InvoiceLifecycleService;
use App\Support\Invoices\IssuedInvoiceDocumentReader;
use App\Support\Invoices\InvoicePdfService;
use App\Support\Invoices\InvoiceVoidService;
use App\Support\Invoices\InvoiceDeliveryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class MarketplaceInvoiceController extends Controller
{
    public function __construct(private readonly InvoiceDraftService $invoices, private readonly InvoiceLifecycleService $lifecycle,
        private readonly IssuedInvoiceDocumentReader $documents, private readonly InvoicePdfService $pdfs, private readonly InvoiceVoidService $voids, private readonly InvoiceDeliveryService $deliveries) {}

    private function page(string $view,array $data): Response
    {
        return response()->view('invoices.'.$view,$data)->withHeaders([
            'Cache-Control'=>'private, no-store','X-Robots-Tag'=>'noindex, nofollow, noarchive',
            'Referrer-Policy'=>'no-referrer',
        ]);
    }

    private function index(Request $request,bool $studio): Response
    {
        abort_unless(MarketplaceInvoicePolicy::enabled(),404);
        $allowed=$studio?MarketplaceInvoice::STATUSES:['issued','void'];
        $data=$request->validate(['status'=>['nullable','string',Rule::in($allowed)]]);
        $status=$data['status']??null;
        return $this->page('index',['studio'=>$studio,'statuses'=>$allowed,'status'=>$status,
            'invoices'=>$this->invoices->list($request->user(),$studio,$status)]);
    }

    public function studioIndex(Request $request): Response { return $this->index($request,true); }
    public function accountIndex(Request $request): Response { return $this->index($request,false); }

    public function preview(Request $request): Response
    {
        abort_unless(MarketplaceInvoicePolicy::writesEnabled() && $request->user()->isCreator(),404);
        $data=$request->validate(['order_reference'=>['required','string','regex:/^[1-9][0-9]{9}$/D']]);
        return $this->page('preview',['source'=>$this->invoices->preview($request->user(),$data['order_reference']),
            'requestId'=>(string)Str::uuid()]);
    }

    private function show(Request $request,bool $studio,string $invoice): Response
    {
        return DB::transaction(function()use($request,$studio,$invoice): Response {
            $detail=$this->invoices->detail($request->user(),$studio,$invoice);
            $document=in_array($detail['status'],['issued','void'],true)
                ? $this->documents->read($request->user(),$studio,$invoice) : null;
            $voidHistory=null;
            if($document && $detail['status']==='void'){
                $record=MarketplaceInvoice::query()->where('public_id',$invoice)->lockForUpdate()->firstOrFail();
                $voidHistory=InvoiceVoidService::history($record);
            }
            return $this->page('show',['studio'=>$studio,'invoice'=>$detail,'document'=>$document,
                'voidHistory'=>$voidHistory,
                'deliveryHistory'=>$studio && $document?$this->deliveries->history($request->user(),$invoice):[],
                'canReviewDelivery'=>$studio && $document && InvoiceDeliveryService::enabled()
                    && $this->pdfs->available($invoice,$detail['status']==='void'?'void':'original'),
                'canReviewVoid'=>$studio && $document && $detail['status']==='issued' && InvoiceVoidService::enabled()
                    && $detail['snapshot_valid'] && $detail['payment_state']==='unpaid',
                'pdfAvailable'=>$document && $this->pdfs->available($invoice,$detail['status']==='void'?'void':'original'),
                'pdfEnabled'=>InvoicePdfService::enabled(),
                'canReviewIssue'=>$studio && $detail['status']==='draft' && $this->nativeIssuanceEnabled()
                    && $detail['snapshot_valid'] && $detail['payment_state']==='unpaid',
                'updateRequest'=>(string)Str::uuid(),'clearRequest'=>(string)Str::uuid(),'discardRequest'=>(string)Str::uuid()]);
        },3);
    }

    public function studioShow(Request $request,string $invoice): Response { return $this->show($request,true,$invoice); }
    public function accountShow(Request $request,string $invoice): Response { return $this->show($request,false,$invoice); }

    private function pdf(Request $request,bool $studio,string $invoice): Response
    {
        $artifact=$this->pdfs->download($request->user(),$studio,$invoice);
        return response($artifact['bytes'],200,[
            'Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="'.$artifact['number'].'.pdf"',
            'Content-Length'=>(string)strlen($artifact['bytes']),
            'Cache-Control'=>'private, no-store','X-Robots-Tag'=>'noindex, nofollow, noarchive',
            'Referrer-Policy'=>'no-referrer','X-Content-Type-Options'=>'nosniff',
            'Content-Security-Policy'=>"default-src 'none'; sandbox",
        ]);
    }
    public function studioPdf(Request $request,string $invoice): Response {return $this->pdf($request,true,$invoice);}
    public function accountPdf(Request $request,string $invoice): Response {return $this->pdf($request,false,$invoice);}

    private function nativeIssuanceEnabled(): bool
    {
        return MarketplaceInvoicePolicy::enabled()
            && config('invoice_lifecycle.native_issuance_enabled')===true
            && config('invoice_lifecycle.issuance_enabled')===true
            && config('invoice_lifecycle.numbering_reconciled')===true
            && config('invoice_lifecycle.billing_identity_approved')===true;
    }

    public function issueReview(Request $request,string $invoice): Response
    {
        abort_unless($this->nativeIssuanceEnabled(),404);
        $preview=$this->lifecycle->preview($request->user(),$invoice);
        return $this->page('issue-review',['preview'=>$preview,'requestId'=>(string)Str::uuid()]);
    }

    public function issue(Request $request,string $invoice): RedirectResponse
    {
        abort_unless($this->nativeIssuanceEnabled(),404);
        $rules=['expected_version'=>['required','string','regex:/^[a-f0-9]{64}$/D'],
            'request_id'=>['required','string','uuid'],'confirm'=>['required','in:1']];
        if (array_diff(array_keys($request->all()),[...array_keys($rules),'_token'])) {
            throw ValidationException::withMessages(['request'=>'Unsupported issuance fields.']);
        }
        $data=$request->validate($rules);
        if ($data['confirm']!=='1') throw ValidationException::withMessages(['confirm'=>'Explicit confirmation is required.']);
        $result=$this->lifecycle->issue($request->user(),$invoice,$data['expected_version'],$data['request_id'],true);
        return redirect()->route('studio.invoices.show',$result['invoice_id'])
            ->with('status',$result['replayed']?'Previous confirmed issuance returned.':'Invoice issued. No payment or email was sent.')
            ->withHeaders(['Cache-Control'=>'private, no-store','X-Robots-Tag'=>'noindex, nofollow, noarchive','Referrer-Policy'=>'no-referrer']);
    }

    public function voidReview(Request $request,string $invoice): Response
    {
        abort_unless(InvoiceVoidService::enabled(),404);
        if(array_diff(array_keys($request->all()),['reason','_token']))
            throw ValidationException::withMessages(['request'=>'Unsupported void review fields.']);
        $data=$request->validate(['reason'=>['required','string','max:180']]);
        return $this->page('void-review',['preview'=>$this->voids->preview($request->user(),$invoice,$data['reason']),
            'requestId'=>(string)Str::uuid()]);
    }

    public function voidInvoice(Request $request,string $invoice): RedirectResponse
    {
        abort_unless(InvoiceVoidService::enabled(),404);
        $rules=['reason'=>['required','string','max:180'],'expected_version'=>['required','string','regex:/^[a-f0-9]{64}$/D'],
            'request_id'=>['required','string','uuid'],'confirm'=>['required','in:1']];
        if(array_diff(array_keys($request->all()),[...array_keys($rules),'_token']))
            throw ValidationException::withMessages(['request'=>'Unsupported void fields.']);
        $data=$request->validate($rules);
        if($data['confirm']!=='1')throw ValidationException::withMessages(['confirm'=>'Explicit confirmation is required.']);
        $result=$this->voids->void($request->user(),$invoice,$data['reason'],$data['expected_version'],$data['request_id'],true);
        return redirect()->route('studio.invoices.show',$result['invoice_id'])
            ->with('status',$result['replayed']?'Previous confirmed void returned.':'Invoice voided. Order and payment remain unchanged.')
            ->withHeaders(['Cache-Control'=>'private, no-store','X-Robots-Tag'=>'noindex, nofollow, noarchive','Referrer-Policy'=>'no-referrer']);
    }

    public function deliveryReview(Request $request,string $invoice): Response
    {
        abort_unless(InvoiceDeliveryService::enabled(),404);
        return $this->page('delivery-review',['preview'=>$this->deliveries->preview($request->user(),$invoice),
            'requestId'=>(string)Str::uuid()]);
    }

    public function deliverInvoice(Request $request,string $invoice): RedirectResponse
    {
        abort_unless(InvoiceDeliveryService::enabled(),404);
        $rules=['expected_version'=>['required','string','regex:/^[a-f0-9]{64}$/D'],
            'request_id'=>['required','string','uuid'],'confirm'=>['required','in:1']];
        if(array_diff(array_keys($request->all()),[...array_keys($rules),'_token']))
            throw ValidationException::withMessages(['request'=>'Unsupported delivery fields.']);
        $data=$request->validate($rules);
        if($data['confirm']!=='1')throw ValidationException::withMessages(['confirm'=>'Explicit confirmation is required.']);
        $result=$this->deliveries->request($request->user(),$invoice,$data['expected_version'],$data['request_id'],true);
        return redirect()->route('studio.invoices.show',$result['invoice_id'])
            ->with('status',$result['replayed']?'Previous confirmed delivery request returned.':'Invoice delivery queued; email not yet sent.')
            ->withHeaders(['Cache-Control'=>'private, no-store','X-Robots-Tag'=>'noindex, nofollow, noarchive','Referrer-Policy'=>'no-referrer']);
    }

    private function execute(Request $request,string $action,?string $invoice=null): RedirectResponse
    {
        abort_unless(MarketplaceInvoicePolicy::writesEnabled() && $request->user()->isCreator(),404);
        $rules=['expected_version'=>['required','string','regex:/^[a-f0-9]{64}$/D'],
            'request_id'=>['required','string','uuid'],'confirm'=>['required','in:1']];
        if ($action==='create') $rules['order_reference']=['required','string','regex:/^[1-9][0-9]{9}$/D'];
        if ($action!=='discard') $rules['due_on']=[$action==='update'?'present':'sometimes','nullable','string','date_format:Y-m-d'];
        // Native HTML transport has only these fields plus CSRF/method. Reject
        // injected totals, status, ownership, recipient and notification flags.
        $unknown=array_diff(array_keys($request->all()),[...array_keys($rules),'_token','_method']);
        if ($unknown) throw ValidationException::withMessages(['request'=>'Unsupported invoice fields.']);
        $data=$request->validate($rules);
        if ($data['confirm']!=='1') throw ValidationException::withMessages(['confirm'=>'Explicit confirmation is required.']);
        $result=$this->invoices->mutate($request->user(),$action,$invoice??$data['order_reference'],
            $data['expected_version'],$data['request_id'],true,$data['due_on']??null);
        return redirect()->route('studio.invoices.show',$result['invoice_id'])->with('status',
            $result['replayed']?'Previous confirmed operation returned.':'Private invoice draft operation completed.');
    }

    public function store(Request $request): RedirectResponse { return $this->execute($request,'create'); }
    public function update(Request $request,string $invoice): RedirectResponse { return $this->execute($request,'update',$invoice); }
    public function discard(Request $request,string $invoice): RedirectResponse { return $this->execute($request,'discard',$invoice); }
}
