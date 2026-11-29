<?php
/** QA-only fixed-vocabulary diagnostics. Never serialize request data or configuration values. */
declare(strict_types=1);
final class Phase4F8AHttpDiagnostics
{
    public const KEYS = ['ROOT','SAPI','HTTP_FLAG','ENV_APP','ENV_SOCKET','ENV_DATABASE','ENV_DB_URL','REMOTE','HOST','URI','METHOD','ENV_DRIVER','ENV_MAIL','SERVER_DRIVER','SERVER_DATABASE','SERVER_MAIL','SUPERGLOBAL_DRIVER','SUPERGLOBAL_DATABASE','SUPERGLOBAL_MAIL','BOOTSTRAP','APP_ENV','DB_DRIVER','DB_SOCKET','DB_DATABASE','DB_URL_EMPTY','MAIL_ARRAY','DB_IDENTITY','MCP_ENABLED','MCP_WRITES_ENABLED','CANONICAL_ISSUER','INVOICE_FLAGS','WORKERS_DISABLED','MAINTENANCE_CLEAR','REQUEST_SECURE','REQUEST_HOST','REQUEST_PATH','BEARER_PRESENT','KERNEL_DISPATCH'];
    public static function allPass(array $checks):bool
    {
        foreach($checks as $value)if($value!==true)return false;
        return true;
    }
    public static function format(array $checks):string
    {
        $out='';
        foreach($checks as $key=>$value){
            if(!in_array($key,self::KEYS,true)||($value!==null&&!is_bool($value)))
                throw new \RuntimeException('Invalid QA diagnostic marker');
            $out.='HTTP_QA_'.$key.'='.($value===null?'NOT_RUN':($value?'PASS':'FAIL'))."\n";
        }
        return $out;
    }
    public static function record(string $root,array $checks):void
    {
        if(!preg_match('#^/var/tmp/bambodia-phase4f8a-runtime\.[A-Za-z0-9]+$#D',$root))
            throw new \RuntimeException('Invalid QA diagnostic root');
        $path=$root.'/storage/logs/phase4f8a-http-context.log';
        if(!is_file($path)||is_link($path))throw new \RuntimeException('QA diagnostic file unavailable');
        $out=self::format($checks);
        if(file_put_contents($path,$out,FILE_APPEND|LOCK_EX)!==strlen($out))
            throw new \RuntimeException('QA diagnostic write failed');
    }
    public static function reject(string $origin,int $status):never
    {
        if(!in_array($origin,['REQUEST_GUARD','CONFIG_GUARD'],true))
            throw new \RuntimeException('Invalid QA rejection origin');
        http_response_code($status);
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        echo json_encode(['qa_rejection'=>$origin],JSON_THROW_ON_ERROR);
        exit;
    }
    public static function classify(int $status,string $body):string
    {
        if($status!==403&&$status!==503)return 'OTHER_STATUS';
        if(strlen($body)>8192)return 'UNKNOWN_REJECTION';
        $data=json_decode($body,true);
        if($status===403&&$data===['qa_rejection'=>'REQUEST_GUARD'])return 'REQUEST_GUARD';
        if($status===503&&$data===['qa_rejection'=>'CONFIG_GUARD'])return 'CONFIG_GUARD';
        if($status===503&&$data===['message'=>'Bambodia Manager MCP is not enabled.'])return 'MCP_DISABLED_OR_ISSUER';
        return 'UNKNOWN_REJECTION';
    }
    public static function environmentChecks():array
    {
        $match=static function(array $a,string $key,string $expected):?bool {
            return array_key_exists($key,$a)?$a[$key]===$expected:null;
        };
        return [
            'ENV_DRIVER'=>getenv('DB_CONNECTION')==='mysql',
            'ENV_MAIL'=>getenv('MAIL_MAILER')==='array',
            'SERVER_DRIVER'=>$match($_SERVER,'DB_CONNECTION','mysql'),
            'SERVER_DATABASE'=>$match($_SERVER,'DB_DATABASE','bambodia_invoice_oauthqa'),
            'SERVER_MAIL'=>$match($_SERVER,'MAIL_MAILER','array'),
            'SUPERGLOBAL_DRIVER'=>$match($_ENV,'DB_CONNECTION','mysql'),
            'SUPERGLOBAL_DATABASE'=>$match($_ENV,'DB_DATABASE','bambodia_invoice_oauthqa'),
            'SUPERGLOBAL_MAIL'=>$match($_ENV,'MAIL_MAILER','array'),
        ];
    }
}
