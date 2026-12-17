<?php

namespace App\Support\Security;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Fixed, read-only provider calls. Never persist raw replies, credentials,
 * request paths, IP addresses, or query strings. Cloudflare remains the
 * enforcement authority; this integration cannot change edge settings.
 */
final class CloudflareWafInspector
{
    private const BASE = 'https://api.cloudflare.com/client/v4';
    public const PHASES = [
        'http_request_firewall_custom' => 'Custom WAF',
        'http_ratelimit' => 'Rate limiting',
        'http_request_firewall_managed' => 'Managed WAF',
    ];
    public const SETTINGS = [
        'browser_check' => 'Browser integrity check',
        'ssl' => 'TLS mode',
        'always_use_https' => 'Always use HTTPS',
        'page_shield' => 'Client-side script monitoring',
    ];
    public const SAMPLE_LIMIT = 100;

    public function validZone(string $zoneId, string $token): array
    {
        if (! preg_match('/\A[a-f0-9]{32}\z/i', $zoneId)
            || ! preg_match('/\A[A-Za-z0-9_-]{20,256}\z/', $token)) {
            return ['state'=>'invalid_credentials'];
        }
        $reply = $this->request($token, '/zones/'.$zoneId);
        if ($reply['state'] !== 'available') return $reply;
        $zone = $reply['result'];
        $expected = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        if ($expected === '' || ($zone['name'] ?? null) !== $expected || ($zone['id'] ?? null) !== $zoneId) {
            return ['state'=>'zone_mismatch'];
        }
        $status = $zone['status'] ?? null;
        if (! is_string($status)) return ['state'=>'invalid_response'];
        return ['state'=>'available', 'name'=>$expected, 'status'=>substr($status,0,30),
            'plan'=>$this->short($zone['plan']['name'] ?? null, 'Unknown plan'),
            'plan_id'=>$this->short($zone['plan']['id'] ?? null, ''),
            'paused'=>is_bool($zone['paused'] ?? null) ? $zone['paused'] : null];
    }

    public function inspect(string $zoneId, string $token): array
    {
        $zone = $this->validZone($zoneId,$token);
        if ($zone['state'] !== 'available') return ['state'=>$zone['state']];
        $phases=[]; $fingerprints=[];
        foreach (self::PHASES as $phase=>$label) {
            $reply=$this->request($token, '/zones/'.$zoneId.'/rulesets/phases/'.$phase.'/entrypoint');
            $phases[$phase]=['state'=>$reply['state'],'rules'=>[]];
            if ($reply['state']!=='available') continue;
            $rules=$reply['result']['rules'] ?? null;
            if (! is_array($rules) || ! array_is_list($rules) || count($rules)>1000) {
                $phases[$phase]['state']='invalid_response'; continue;
            }
            $valid=true; $signatures=[];
            foreach ($rules as $rule) {
                if (! is_array($rule) || ! is_string($rule['id'] ?? null) || ! is_bool($rule['enabled'] ?? null)
                    || ! is_string($rule['action'] ?? null) || ! is_string($rule['expression'] ?? null)) {
                    $valid=false; break;
                }
                $rate=is_array($rule['ratelimit'] ?? null)?$rule['ratelimit']:[];
                $phases[$phase]['rules'][]=[
                    'name'=>$this->short($rule['description'] ?? null, 'Unnamed provider rule'),
                    'action'=>$this->short($rule['action'],'Unknown'),
                    'enabled'=>$rule['enabled'],
                    'threshold'=>$this->positiveInt($rate['requests_per_period'] ?? null),
                    'period'=>$this->positiveInt($rate['period'] ?? null),
                    'mitigation'=>$this->positiveInt($rate['mitigation_timeout'] ?? null),
                ];
                // Include expressions, action parameters and order in the digest;
                // do not persist or show their potentially sensitive contents.
                $signatures[]=array_intersect_key($rule,array_flip(['id','description','expression','enabled','action','action_parameters','ratelimit','logging','ref']));
            }
            if (! $valid) {
                $phases[$phase]=['state'=>'invalid_response','rules'=>[]];
                continue;
            }
            $fingerprints[$phase]=hash('sha256',json_encode($this->canonical($signatures), JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE));
        }
        $settings=[];
        foreach (self::SETTINGS as $key=>$label) {
            $path='/zones/'.$zoneId.($key==='page_shield'?'/page_shield':'/settings/'.$key);
            $reply=$this->request($token,$path);
            $settings[$key]=['state'=>$reply['state'],'value'=>null];
            if ($reply['state']!=='available') continue;
            $raw=$key==='page_shield'?($reply['result']['enabled']??null):($reply['result']['value']??null);
            $value=is_bool($raw)?($raw?'on':'off'):(is_string($raw)?$raw:null);
            $allowed=$key==='ssl'?['off','flexible','full','strict','origin_pull']:['on','off'];
            if (! in_array($value,$allowed,true)) $settings[$key]['state']='invalid_response';
            else $settings[$key]['value']=$value;
        }
        $events=$this->events($zoneId,$token);
        return ['state'=>'available','snapshot'=>['zone'=>$zone,'phases'=>$phases,'settings'=>$settings,'events'=>$events],
            'fingerprints'=>$fingerprints];
    }

    private function events(string $zoneId, string $token): array
    {
        $until=now()->utc(); $from=$until->copy()->subHour();
        // Free-plan-compatible sample, not the paid aggregated dataset.
        $query='query WafSample($zoneTag: string, $filter: FirewallEventsAdaptiveFilter_InputObject) { viewer { zones(filter: {zoneTag: $zoneTag}) { firewallEventsAdaptive(filter: $filter, limit: 100, orderBy: [datetime_DESC]) { action source datetime } } } }';
        try {
            $response=$this->client($token)->post(self::BASE.'/graphql',[
                'query'=>$query,'variables'=>['zoneTag'=>$zoneId,'filter'=>[
                    'datetime_geq'=>$from->format('Y-m-d\TH:i:s\Z'),'datetime_leq'=>$until->format('Y-m-d\TH:i:s\Z'),
                ]],
            ]);
        } catch (ConnectionException) {
            return ['state'=>'unreachable'];
        }
        if (! $response->successful()) return ['state'=>$this->httpState($response->status())];
        $body=$response->json();
        if (! is_array($body) || ! empty($body['errors'])) return ['state'=>'analytics_unavailable'];
        $zones=$body['data']['viewer']['zones']??null;
        $rows=is_array($zones)&&count($zones)===1?($zones[0]['firewallEventsAdaptive']??null):null;
        if (! is_array($rows) || ! array_is_list($rows) || count($rows)>self::SAMPLE_LIMIT) return ['state'=>'invalid_response'];
        $actions=[]; $sources=[]; $timeline=[];
        foreach ($rows as $row) {
            if (! is_array($row) || ! is_string($row['action']??null) || ! is_string($row['source']??null)
                || ! is_string($row['datetime']??null)
                || ! preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?Z\z/',$row['datetime'])) {
                return ['state'=>'invalid_response'];
            }
            $action=$this->short($row['action'],'unknown'); $source=$this->short($row['source'],'unknown');
            $actions[$action]=($actions[$action]??0)+1;
            $sources[$source]=($sources[$source]??0)+1;
            $bucket=substr($row['datetime'],0,15).'0Z';
            $timeline[$bucket]=($timeline[$bucket]??0)+1;
        }
        arsort($actions); arsort($sources); ksort($timeline);
        return ['state'=>'available','from'=>$from->toIso8601String(),'until'=>$until->toIso8601String(),
            'sampled'=>count($rows),'capped'=>count($rows)===self::SAMPLE_LIMIT,'actions'=>$actions,'sources'=>$sources,'timeline'=>$timeline];
    }

    private function client(string $token): \Illuminate\Http\Client\PendingRequest
    {
        return Http::acceptJson()->withToken($token)->withoutRedirecting()->connectTimeout(2)->timeout(3);
    }

    private function request(string $token, string $path): array
    {
        try { $response=$this->client($token)->get(self::BASE.$path); }
        catch (ConnectionException) { return ['state'=>'unreachable']; }
        if (! $response->successful()) return ['state'=>$this->httpState($response->status())];
        $body=$response->json();
        if (! is_array($body) || ($body['success']??null)!==true || ! is_array($body['result']??null)) return ['state'=>'invalid_response'];
        return ['state'=>'available','result'=>$body['result']];
    }

    private function httpState(int $status): string
    {
        return match ($status) {
            401,403=>'access_denied', 404=>'not_returned', 429=>'rate_limited',
            default=>'provider_error',
        };
    }

    private function short(mixed $value, string $fallback): string
    {
        return is_string($value)&&$value!==''?mb_substr($value,0,180):$fallback;
    }

    private function positiveInt(mixed $value): ?int
    {
        return is_int($value)&&$value>=0?$value:null;
    }

    private function canonical(array $data): array
    {
        if (! array_is_list($data)) ksort($data);
        foreach ($data as &$value) if (is_array($value)) $value=$this->canonical($value);
        return $data;
    }
}
