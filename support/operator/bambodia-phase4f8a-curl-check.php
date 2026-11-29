<?php
// Standalone synthetic transport check. No application bootstrap, credentials or external requests.
require_once __DIR__.'/BambodiaPhase4F8AHttpConcurrency.php';
final class Phase4F8ACurlCheck
{
    use \Tests\Feature\BambodiaPhase4F8AHttpConcurrency;
    public static function select(bool $modern,bool $legacy):array
    {
        return self::httpProtocolOptions($modern,$legacy);
    }
    public static function configure(\CurlHandle $handle,array $options,array $protocol):void
    {
        self::configureHttpHandle($handle,$options,$protocol);
    }
}
function need(bool $ok,string $message):void
{
    if(!$ok)throw new RuntimeException($message);
}
need(PHP_SAPI==='cli' && extension_loaded('curl'),'CLI cURL required');
need($argc===1 || ($argc===2 && $argv[1]==='--require-both'),'Invalid arguments');
$modern=defined('CURLOPT_PROTOCOLS_STR');
$legacy=defined('CURLOPT_PROTOCOLS')&&defined('CURLPROTO_HTTP');
need($modern||$legacy,'No HTTP-only option');
if($argc===2)need($modern&&$legacy,'Both cURL APIs required for CI');
$auto=Phase4F8ACurlCheck::select($modern,$legacy);
$expected=$modern?[constant('CURLOPT_PROTOCOLS_STR')=>'HTTP']:[constant('CURLOPT_PROTOCOLS')=>constant('CURLPROTO_HTTP')];
need($auto===$expected,'Incorrect automatic selection');
$refused=false;
try{Phase4F8ACurlCheck::select(false,false);}catch(RuntimeException $e){$refused=true;}
need($refused,'Missing protocol restriction was not refused');
echo "HTTP_CURL_FAIL_CLOSED=PASS\n";
foreach(['MODERN'=>$modern,'LEGACY'=>$legacy] as $mode=>$available){
    if(!$available){echo "HTTP_CURL_".$mode."=UNAVAILABLE\n";continue;}
    $protocol=Phase4F8ACurlCheck::select($mode==='MODERN',$mode==='LEGACY');
    $expected=$mode==='MODERN'?[constant('CURLOPT_PROTOCOLS_STR')=>'HTTP']:[constant('CURLOPT_PROTOCOLS')=>constant('CURLPROTO_HTTP')];
    need($protocol===$expected,'Wrong explicit mode');
    foreach(['file:///dev/null','ftp://127.0.0.1:1/','https://127.0.0.1:1/'] as $url){
        $ch=curl_init($url);need($ch instanceof CurlHandle,'cURL init failed');
        Phase4F8ACurlCheck::configure($ch,[],$protocol);
        need(curl_exec($ch)===false && curl_errno($ch)===CURLE_UNSUPPORTED_PROTOCOL,'Non-HTTP protocol not blocked');
        unset($ch);
    }
    // -1 is PHP's CURLOPT_SAFE_UPLOAD, not an invalid option identifier.
    // A valid option with an impossible port exercises libcurl's false return.
    // Use independent handles and do not execute any transfer on these handles.
    $invalid=[CURLOPT_PORT=>65536];
    $ch=curl_init('http://127.0.0.1:1/');
    need($ch instanceof CurlHandle,'cURL init failed');
    need(curl_setopt_array($ch,$invalid)===false,'Native false-return fixture did not fail');
    unset($ch);
    $ch=curl_init('http://127.0.0.1:1/');
    need($ch instanceof CurlHandle,'cURL init failed');
    $refused=false;
    try{Phase4F8ACurlCheck::configure($ch,$invalid,$protocol);}
    catch(RuntimeException $e){$refused=$e->getMessage()==='HTTP cURL option application failed';}
    need($refused,'Native false return did not abort configuration');
    unset($ch);
    // A nonnumeric string key independently exercises PHP's exception path.
    $invalidKey=['not_a_curl_option'=>true];
    $ch=curl_init('http://127.0.0.1:1/');
    need($ch instanceof CurlHandle,'cURL init failed');
    $refused=false;
    try{curl_setopt_array($ch,$invalidKey);}
    catch(ValueError $e){$refused=true;}
    need($refused,'Native invalid key did not throw ValueError');
    unset($ch);
    $ch=curl_init('http://127.0.0.1:1/');
    need($ch instanceof CurlHandle,'cURL init failed');
    $refused=false;
    try{Phase4F8ACurlCheck::configure($ch,$invalidKey,$protocol);}
    catch(ValueError $e){$refused=true;}
    need($refused,'Invalid key did not abort configuration');
    unset($ch);
    echo "HTTP_CURL_".$mode."=PASS\n";
}
need(curl_multi_init() instanceof CurlMultiHandle,'cURL multi unavailable');
echo "HTTP_CURL_NATIVE_FALSE_REFUSED=PASS\nHTTP_CURL_INVALID_KEY_REFUSED=PASS\nHTTP_CURL_NON_HTTP_BLOCKED=PASS\nHTTP_CURL_OPTION_FAILURE_REFUSED=PASS\nHTTP_CURL_COMPATIBILITY=PASS\n";
