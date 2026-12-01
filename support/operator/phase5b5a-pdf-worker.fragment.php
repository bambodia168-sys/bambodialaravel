// Explicit operator invocation only. No scheduler or automatic dispatch in 4F.4.
Artisan::command('invoices:render-pdf {--limit=10}', function (): int {
    $limit=filter_var($this->option('limit'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>50]]);
    if($limit===false){$this->error('Limit must be 1 to 50.');return 1;}
    $service=app(\App\Support\Invoices\InvoicePdfService::class);
    $counts=[];
    for($i=0;$i<$limit;$i++){
        $status=$service->runOne();
        $counts[$status]=($counts[$status]??0)+1;
        if(in_array($status,['idle','disabled'],true))break;
    }
    foreach($counts as $status=>$count)$this->line($status.'='.$count);
    return isset($counts['failed'])||isset($counts['retry'])||isset($counts['lost_lease'])?1:0;
})->purpose('Process bounded original and void invoice PDF intents; never send mail or change payments');
