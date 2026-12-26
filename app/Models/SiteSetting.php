<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Support\RequestReadMemo;

class SiteSetting extends Model
{
    public $incrementing = false;
    protected $primaryKey = 'key';
    protected $keyType = 'string';
    protected $fillable = ['key','value','updated_by'];

    public const DEFINITIONS = [
        'appearance.hero_eyebrow' => [
            'group'=>'appearance','label'=>'Homepage eyebrow',
            'description'=>'Short introductory label displayed above the homepage headline.',
            'type'=>'text','default'=>'A marketplace for independent work','max'=>120,
        ],
        'appearance.hero_title_en' => [
            'group'=>'appearance','label'=>'Homepage headline (English)',
            'description'=>'The main homepage title shown to visitors using English.',
            'type'=>'text','default'=>'Digital creations and expert talent, in one place.','max'=>180,
        ],
        'appearance.hero_intro_en' => [
            'group'=>'appearance','label'=>'Homepage introduction (English)',
            'description'=>'The introductory paragraph on the homepage for English visitors.',
            'type'=>'text','default'=>'Discover licensed digital products, freelancers, projects and services.','max'=>600,
        ],
        'appearance.hero_search_enabled' => [
            'group'=>'appearance','label'=>'Show homepage search',
            'description'=>'Show or hide the homepage search form, without changing access to the actual search endpoint.',
            'type'=>'bool','default'=>'1',
        ],
        'appearance.hero_categories_enabled' => [
            'group'=>'appearance','label'=>'Show homepage categories',
            'description'=>'Show or hide the four marketplace type quick links on the homepage.',
            'type'=>'bool','default'=>'1',
        ],
        'identity.name' => ['group'=>'identity','label'=>'Site name',
            'description'=>'Official website name in browser titles and brand alternative text.',
            'type'=>'text','default'=>'Bambodia','max'=>80],
        'identity.tagline' => ['group'=>'identity','label'=>'Site tagline',
            'description'=>'Short public summary for the web-app manifest.',
            'type'=>'text','default'=>'Licensed Digital Marketplace','max'=>160],
        'identity.description' => ['group'=>'identity','label'=>'Site description',
            'description'=>'Public identity summary used as metadata fallback.',
            'type'=>'textarea','default'=>'A marketplace for licensed digital products, creators, projects and services.','max'=>1200],
        'identity.contact_phone' => ['group'=>'identity','label'=>'Contact telephone',
            'description'=>'Optional private site identity information, not automatically published.',
            'type'=>'optional_text','default'=>'','max'=>50],
        'identity.company_address' => ['group'=>'identity','label'=>'Business information',
            'description'=>'Optional registered business information. Not automatically published.',
            'type'=>'textarea','default'=>'','max'=>600],
        'identity.receipt_address' => ['group'=>'identity','label'=>'Public receipt address',
            'description'=>'Business address displayed on the public receipt verification page.',
            'type'=>'textarea','default'=>'','max'=>300],
        'seo.default_title' => ['group'=>'seo','label'=>'Default search title',
            'description'=>'Title used when the page has no specific SEO override.',
            'type'=>'text','default'=>'Bambodia · Licensed Digital Marketplace','max'=>180],
        'seo.default_description' => ['group'=>'seo','label'=>'Default meta description',
            'description'=>'Fallback description when a page provides none.',
            'type'=>'textarea','default'=>'Discover licensed digital products, independent creators, and freelance services on Bambodia.','max'=>320],
        'seo.default_keywords' => ['group'=>'seo','label'=>'Default meta keywords',
            'description'=>'Optional keywords; major search engines may ignore this field.',
            'type'=>'optional_text','default'=>'','max'=>400],
        'seo.default_robots' => ['group'=>'seo','label'=>'Default search indexing',
            'description'=>'Indexing directive for public pages without individual override.',
            'type'=>'select','default'=>'index,follow','options'=>['index,follow','noindex,nofollow']],
        'seo.facebook_app_id' => ['group'=>'seo','label'=>'Facebook App ID',
            'description'=>'Public Meta application ID for Facebook link sharing. Leave blank to omit the tag; no App Secret is needed.','type'=>'optional_text','default'=>'1535118671777032','max'=>32],
        'seo.default_og_image' => ['group'=>'seo','label'=>'Default social preview image',
            'description'=>'Optional public HTTPS image URL for Open Graph sharing.',
            'type'=>'url','default'=>'','max'=>400],
        'seo.structured_data' => ['group'=>'seo','label'=>'Structured data',
            'description'=>'Publish eligible Organization, WebSite, Product, Service, Article and BreadcrumbList JSON-LD.',
            'type'=>'bool','default'=>'1'],
        'seo.hreflang' => ['group'=>'seo','label'=>'Multilingual hreflang',
            'description'=>'Advertise enabled-language equivalents of indexable public pages.',
            'type'=>'bool','default'=>'1'],
        'seo.block_ai_crawlers' => ['group'=>'seo','label'=>'Disallow selected AI crawlers',
            'description'=>'Ask GPTBot, ClaudeBot and Google-Extended not to crawl; Google Search and the sitemap remain available.',
            'type'=>'bool','default'=>'0'],
        'site.default_theme' => [
            'group'=>'system','label'=>'Default display theme',
            'description'=>'Theme used by visitors without an existing light/dark preference.',
            'type'=>'select','default'=>'light','options'=>['light','dark'],
        ],
        'site.default_locale' => [
            'group'=>'system','label'=>'Default guest language',
            'description'=>'Language used for guests who have not selected a preferred language.',
            'type'=>'select','default'=>'en','options'=>['en','zh','km','ko','ja','th','vi','de','fr','hi','id','ms','es'],
        ],
        'site.support_email' => [
            'group'=>'system','label'=>'Public support email',
            'description'=>'Optional mailto contact displayed in the public footer. This does not configure SMTP.',
            'type'=>'email','default'=>'','max'=>254,
        ],
    ];

    public static function setting(string $key, ?string $default=null): string
    {
        if(!array_key_exists($key,self::DEFINITIONS)){
            throw new \InvalidArgumentException('Unknown site setting.');
        }

        $values = self::publicReadValues([$key]);

        return (string)($values->get($key) ?? $default ?? self::DEFINITIONS[$key]['default']);
    }

    /** The fixed presentation keys share one read-only request snapshot.
     * Security and other mutable operational decisions continue their own reads.
     */
    public static function publicReadValues(array $keys): \Illuminate\Support\Collection
    {
        // Only the immutable catalog of keys is static, never their values.
        static $known;
        if ($known === null) {
            $known = array_keys(self::DEFINITIONS);
            foreach (array_keys(SiteLanguage::CATALOG) as $locale) {
                foreach (array_keys(\App\Support\SiteIdentity::FIELDS) as $field) {
                    $known[] = \App\Support\SiteIdentity::settingKey($locale, $field);
                }
            }
        }
        $load = fn () => self::query()->whereIn('key', $keys)->pluck('value','key');
        if (array_diff($keys, $known)) return $load();

        return RequestReadMemo::remember(
            self::class,
            fn () => self::query()->whereIn('key', $known)->pluck('value','key'),
            $load,
        )->only($keys);
    }

    public static function enabled(string $key): bool { return self::setting($key)==='1'; }
}
