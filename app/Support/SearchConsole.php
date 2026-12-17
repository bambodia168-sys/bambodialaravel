<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

final class SearchConsole
{
    private const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';
    private const API = 'https://www.googleapis.com/webmasters/v3/sites/';
    private const INSPECTION = 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect';
    private const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

    public function configured(): bool
    {
        return is_string(config('seo.search_console.credentials')) && config('seo.search_console.credentials') !== ''
            && is_string(config('seo.search_console.property')) && config('seo.search_console.property') !== '';
    }

    public function property(): string
    {
        return (string) config('seo.search_console.property');
    }

    private function token(): string
    {
        $file = realpath((string) config('seo.search_console.credentials'));
        if (! $file || ! is_file($file) || ! is_readable($file) || str_starts_with($file, realpath(public_path()).DIRECTORY_SEPARATOR)) {
            throw new \RuntimeException('Search Console credential file is unavailable.');
        }
        $account = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        if (($account['type'] ?? null) !== 'service_account' || ! is_string($account['client_email'] ?? null) || ! is_string($account['private_key'] ?? null)) {
            throw new \RuntimeException('Invalid service account credentials.');
        }
        $encode = static fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $now = time();
        $jwt = $encode(json_encode(['alg'=>'RS256','typ'=>'JWT'], JSON_THROW_ON_ERROR)).'.'.$encode(json_encode([
            'iss'=>$account['client_email'], 'scope'=>self::SCOPE, 'aud'=>self::TOKEN_ENDPOINT, 'iat'=>$now, 'exp'=>$now+3000,
        ], JSON_THROW_ON_ERROR));
        if (! openssl_sign($jwt, $signature, $account['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Could not sign service account request.');
        }
        $response = Http::asForm()->withoutRedirecting()->connectTimeout(4)->timeout(10)->post(self::TOKEN_ENDPOINT, [
            'grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion'=>$jwt.'.'.$encode($signature),
        ]);
        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw new \RuntimeException('Google could not authorize the service account.');
        }
        return $token;
    }

    private function client(string $token): \Illuminate\Http\Client\PendingRequest
    {
        return Http::acceptJson()->withToken($token)->withoutRedirecting()->connectTimeout(4)->timeout(12);
    }

    public function report(): array
    {
        if (! $this->configured()) return ['state'=>'not_configured'];
        try {
            return Cache::remember('seo.search-console.report.'.hash('sha256', $this->property().'|'.config('seo.search_console.credentials')), now()->addMinutes(15), function (): array {
                $token = $this->token();
                $client = $this->client($token);
                $endpoint = self::API.rawurlencode($this->property());
                $end = now('America/Los_Angeles')->subDays(3)->toDateString();
                $start = now('America/Los_Angeles')->subDays(30)->toDateString();
                $body = ['startDate'=>$start,'endDate'=>$end,'type'=>'web','dataState'=>'final'];
                $totals = $client->post($endpoint.'/searchAnalytics/query', $body);
                $pages = $client->post($endpoint.'/searchAnalytics/query', $body+['dimensions'=>['page'],'rowLimit'=>10]);
                $maps = $client->get($endpoint.'/sitemaps');
                if (! $totals->successful() || ! $pages->successful() || ! $maps->successful()) throw new \RuntimeException('Google report unavailable.');
                return ['state'=>'connected','start'=>$start,'end'=>$end,'totals'=>$totals->json('rows.0', []),
                    'pages'=>$pages->json('rows', []),'sitemaps'=>$maps->json('sitemap', []),'updated'=>now()->toIso8601String()];
            });
        } catch (\Throwable) {
            // Never log or display request bodies, assertions, private keys or Google tokens.
            return ['state'=>'unavailable'];
        }
    }

    public function inspect(string $url): array
    {
        if (! $this->configured()) return ['state'=>'not_configured'];
        try {
            $response = $this->client($this->token())->post(self::INSPECTION, ['inspectionUrl'=>$url,'siteUrl'=>$this->property(),'languageCode'=>'en-US']);
            if (! $response->successful()) return ['state'=>'unavailable'];
            $data = $response->json('inspectionResult.indexStatusResult', []);
            return ['state'=>'connected','url'=>$url,'verdict'=>$data['verdict'] ?? 'Unknown',
                'coverage'=>$data['coverageState'] ?? 'Not reported','last_crawl'=>$data['lastCrawlTime'] ?? null,
                'google_canonical'=>$data['googleCanonical'] ?? null,'user_canonical'=>$data['userCanonical'] ?? null];
        } catch (\Throwable) {
            return ['state'=>'unavailable'];
        }
    }
}
