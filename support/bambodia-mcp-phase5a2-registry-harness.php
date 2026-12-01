<?php
namespace App\Support\Mcp {
    class OperationalReadTools {
        public static function definitions(): array { return array_map(fn($n)=>['name'=>$n],['bambodia_accounts_summary','bambodia_orders_summary','bambodia_review_queue','bambodia_support_summary','bambodia_notifications_summary','bambodia_email_delivery_summary']); }
    }
    class AdvancedContentTools {
        public static function definitions(bool $w): array {
            return array_map(fn($n)=>['name'=>$n],array_merge(['bambodia_categories','bambodia_content_summary','bambodia_media_search','bambodia_draft_validate','bambodia_draft_preview'],$w?['bambodia_draft_duplicate','bambodia_content_metadata','bambodia_media_metadata']:[]));
        }
    }
    class CommerceReadTools {
        public static function definitions(): array { return array_map(fn($n)=>['name'=>$n],['bambodia_orders_list','bambodia_order_get','bambodia_transactions_summary','bambodia_receipt_get','bambodia_licenses_list','bambodia_license_get']); }
    }
    class ProjectReadTools {
        public static function definitions(): array { return array_map(fn($n)=>['name'=>$n],['bambodia_tracking_list','bambodia_tracking_get','bambodia_contracts_list','bambodia_milestones_list']); }
    }
    class ProjectWriteTools {
        public static function definitions(bool $w): array { return $w?array_map(fn($n)=>['name'=>$n],['bambodia_tracking_task_create','bambodia_tracking_task_update','bambodia_contract_milestone_create','bambodia_tracking_comment_create']):[]; }
    }
    class InvoiceReadTools {
        public static function definitions(): array { return array_map(fn($n)=>['name'=>$n],['bambodia_invoices_list','bambodia_invoice_get','bambodia_invoices_summary','bambodia_invoice_source_preview']); }
    }
    class InvoiceWriteTools {
        public static function definitions(bool $w): array { return $w?array_map(fn($n)=>['name'=>$n],['bambodia_invoice_draft_create','bambodia_invoice_draft_update','bambodia_invoice_draft_discard']):[]; }
    }
    class ContractMilestoneWriteTools {
        public const NAMES=['bambodia_contract_milestone_update','bambodia_contract_milestone_delete'];
        public static function definitions(bool $w): array {
            return $w && \config('mcp_contract_drafts.milestone_writes_enabled')?array_map(fn($n)=>['name'=>$n],self::NAMES):[];
        }
        public function call($name,$args,$owner,$read,$write): array {
            return $read && $write && \config('mcp_contract_drafts.milestone_writes_enabled')?['called'=>$name,'read'=>$read,'write'=>$write]:['isError'=>true];
        }
    }
}
namespace {
    $globalWrites=true; $milestoneWrites=true;
    function config($name,$default=false) { global $globalWrites,$milestoneWrites; return match($name) {
        'mcp.production_writes_enabled'=>$globalWrites,
        'mcp_contract_drafts.milestone_writes_enabled'=>$milestoneWrites,
        default=>$default,
    }; }
    function app($class) { return new $class; }
    class FixtureGrant {
        public function __construct(private bool $read,private bool $write) {}
        public function allows($scope): bool { return $scope==='mcp.read'?$this->read:($scope==='mcp.write'&&$this->write); }
    }
    function verify($ok,$why) { if (!$ok) throw new \RuntimeException($why); }
    require $argv[1];
    eval(str_replace('class FixtureController {','class CandidateController {',substr(file_get_contents($argv[2]),5)));
    $old=new FixtureController; $new=new CandidateController;
    foreach ([[true,true],[true,false],[false,true],[false,false]] as [$globalWrites,$milestoneWrites]) {
        $a=array_column($old->list(),null,'name'); $b=array_column($new->list(),null,'name');
        verify(count($a)===($globalWrites?45:29),'Baseline count');
        $active=$globalWrites&&$milestoneWrites;
        verify(count($b)===count($a)+($active?2:0)&&count($b)===count($new->list()),'Candidate count');
        foreach ($a as $name=>$definition) verify(($b[$name]??null)===$definition,'Existing definition changed');
        foreach (\App\Support\Mcp\ContractMilestoneWriteTools::NAMES as $name) {
            verify(isset($b[$name])===$active,'Discovery gate');
            if ($active) {
                verify($b[$name]['securitySchemes']===[['type'=>'oauth2','scopes'=>['mcp:use','mcp.write']]],'Write scope');
                verify($b[$name]['_meta']['securitySchemes']===$b[$name]['securitySchemes'],'Meta scope');
                verify($new->invoke($name,new FixtureGrant(true,true))===['called'=>$name,'read'=>true,'write'=>true],'Dispatch');
            } else {
                verify(($new->invoke($name,new FixtureGrant(true,true))['isError']??false)===true,'Disabled invocation');
            }
            foreach ([[true,false],[false,true],[false,false]] as [$r,$w])
                verify(($new->invoke($name,new FixtureGrant($r,$w))['isError']??false)===true,'Scope denial');
        }
    }
    echo "PASS: synthetic 45/47 registry, unchanged prior definitions, separate gates and dispatch\n";
}
