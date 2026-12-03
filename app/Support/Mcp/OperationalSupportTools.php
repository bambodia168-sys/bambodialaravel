<?php

namespace App\Support\Mcp;

use App\Models\{SupportTicket,User};
use App\Support\SupportTicketContext;

final class OperationalSupportTools
{
    public const READ=['bambodia_support_tickets_list','bambodia_support_ticket_get'];

    public function __construct(private readonly OperationalSupportReader $reader) {}

    public static function definitions(User $owner,bool $mayRead): array
    {
        if(!OperationalSupportReader::actor($owner,$mayRead,'own'))return [];
        $scope=['type'=>'string','enum'=>OperationalSupportReader::SCOPES,'default'=>'own'];
        $page=['type'=>'integer','minimum'=>1,'maximum'=>1000,'default'=>1];
        $date=['type'=>'string','format'=>'date','description'=>'UTC calendar date; both bounds required, at most 90 days inclusive.'];
        $annotations=['readOnlyHint'=>true,'destructiveHint'=>false,'idempotentHint'=>true,'openWorldHint'=>false];
        return [
            ['name'=>self::READ[0],'description'=>'List authorized support ticket metadata. Own scope is default; managed requires native support_center capability. Search public ID prefixes or reviewed safe subject phrases only; arbitrary private text is withheld. No credentials or attachments.',
             'inputSchema'=>['type'=>'object','properties'=>[
                 'scope'=>$scope,'status'=>['type'=>'string','enum'=>array_keys(SupportTicket::STATUSES)],
                 'issue_type'=>['type'=>'string','enum'=>array_keys(SupportTicketContext::ISSUES)],
                 'q'=>['type'=>'string','minLength'=>1,'maxLength'=>100,'description'=>'Public ID prefix or substring of a reviewed safe subject phrase.'],
                 'updated_from'=>$date,'updated_to'=>$date,'page'=>$page,'per_page'=>['type'=>'integer','enum'=>[10,20,30],'default'=>10],
             ],'additionalProperties'=>false],'annotations'=>$annotations],
            ['name'=>self::READ[1],'description'=>'Inspect an authorized support ticket, metadata by default. Opt in to bounded conversation excerpts from reviewed safe phrases only; other text withheld. No credentials, contacts, attachments, or ticket changes.',
             'inputSchema'=>['type'=>'object','properties'=>[
                 'ticket_id'=>['type'=>'string','pattern'=>'^[1-9][0-9]{8}$'],'scope'=>$scope,
                 'include_messages'=>['type'=>'boolean','default'=>false],'message_page'=>$page,
                 'message_per_page'=>['type'=>'integer','enum'=>[10,20],'default'=>10],
             ],'required'=>['ticket_id'],'additionalProperties'=>false],'annotations'=>$annotations],
        ];
    }

    public function call(string $name,array $args,User $owner,bool $mayRead): array
    {
        return $this->reader->read($name,$args,$owner,$mayRead);
    }
}
