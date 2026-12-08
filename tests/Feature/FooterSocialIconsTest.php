<?php

namespace Tests\Feature;

use App\Models\SiteSocialLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class FooterSocialIconsTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_configured_platform_renders_a_distinct_accessible_svg_in_the_public_footer(): void
    {
        $this->withoutVite();
        // RefreshDatabase migrations may insert default footer social links.
        // Isolate the fixture set only in the configured in-memory test database.
        $this->assertSame('sqlite', (new SiteSocialLink())->getConnection()->getDriverName());
        $this->assertSame(':memory:', (new SiteSocialLink())->getConnection()->getDatabaseName());
        SiteSocialLink::query()->delete();
        $this->assertSame(0, SiteSocialLink::query()->count());
        foreach (array_reverse(SiteSocialLink::PLATFORMS, true) as $platform => $label) {
            SiteSocialLink::create([
                'platform' => $platform,
                'label' => 'Footer fixture '.$label,
                'url' => 'https://example.test/'.$platform,
                'sort_order' => array_search($platform, array_keys(SiteSocialLink::PLATFORMS), true),
                'is_active' => true,
            ]);
        }
        SiteSocialLink::create(['platform'=>'facebook','label'=>'Hidden footer fixture','url'=>'https://example.test/hidden','sort_order'=>0,'is_active'=>false]);
        $html = $this->get('/')->assertOk()->getContent();
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {$dom->loadHTML($html, LIBXML_NONET);} finally {libxml_clear_errors();libxml_use_internal_errors($previous);}
        $xpath = new \DOMXPath($dom);
        $links = $xpath->query('//footer//div[contains(concat(" ",normalize-space(@class)," ")," footer-social ")]/a');
        $this->assertCount(count(SiteSocialLink::PLATFORMS),$links);
        $drawings=[];
        foreach (SiteSocialLink::PLATFORMS as $platform=>$label) {
            $link=$links->item(array_search($platform,array_keys(SiteSocialLink::PLATFORMS),true));
            $this->assertSame('https://example.test/'.$platform,$link->getAttribute('href'));
            $this->assertSame('Footer fixture '.$label,$link->getAttribute('aria-label'));
            $this->assertSame('_blank',$link->getAttribute('target'));
            $this->assertStringContainsString('noopener noreferrer',$link->getAttribute('rel'));
            $svg=$xpath->query('./*[local-name()="svg"]',$link);
            $this->assertCount(1,$svg);
            $glyph=$svg->item(0);
            $this->assertSame($platform,$glyph->getAttribute('data-social-brand'));
            $this->assertSame('26',$glyph->getAttribute('width'));
            $this->assertSame('26',$glyph->getAttribute('height'));
            $this->assertSame('true',$glyph->getAttribute('aria-hidden'));
            $drawing='';
            foreach($glyph->childNodes as $child){if($child instanceof \DOMElement)$drawing.=$dom->saveXML($child);}
            $this->assertNotSame('',$drawing);
            $drawings[]=$drawing;
        }
        $this->assertCount(10,array_unique($drawings));
        $this->assertStringNotContainsString('Hidden footer fixture',$html);
        $this->assertSame('social-website',(new SiteSocialLink(['platform'=>'unknown']))->iconName());
    }

    public function test_motion_and_responsive_size_are_scoped_to_public_footer(): void
    {
        $css=file_get_contents(public_path('css/footer-two-tone-themes.css'));
        $this->assertStringContainsString('width: 46px',$css);
        $this->assertStringContainsString('width: 26px',$css);
        $this->assertStringContainsString('transform: translateY(-3px)',$css);
        $this->assertStringContainsString('transform: scale(1.12)',$css);
        $this->assertStringContainsString('flex-wrap: wrap',$css);
        $this->assertStringContainsString('@media (prefers-reduced-motion: reduce)',$css);
        $this->assertStringContainsString('transition: none;transform: none',$css);

        // All interactive states must remain transparent, with no tile or shadow.
        $this->assertMatchesRegularExpression('/footer-social a\s*\{[^}]*display: inline-grid;[^}]*border: 0;[^}]*background: transparent;[^}]*box-shadow: none;/s', $css);
        $this->assertMatchesRegularExpression('/footer-social a:focus-visible\s*\{[^}]*border: 0;[^}]*background: transparent;[^}]*box-shadow: none;/s', $css);
        $this->assertMatchesRegularExpression('/footer-social a:active\s*\{[^}]*background: transparent;[^}]*border: 0;[^}]*box-shadow: none;/s', $css);
        $this->assertStringContainsString('align-items: center;', $css);
        $this->assertStringContainsString('gap: 4px;', $css);
        $this->assertStringContainsString('outline: 2px solid var(--footer-focus-ring)', $css);
    }
}
