<?php

namespace App\Support;

use App\Models\ContentEntry;
use App\Models\MarketplaceListing;
use App\Models\SiteSetting;
use Illuminate\Http\Request;

final class SeoStructuredData
{
    public static function graph(Request $request, string $canonical, string $title, string $description, string $image, ?MarketplaceListing $listing = null, ?ContentEntry $entry = null): array
    {
        if (! SiteSetting::enabled('seo.structured_data')) return [];
        $home = SeoIndexing::absolute('/');
        $name = SiteSetting::setting('identity.name');
        $url = $canonical;
        $organization = ['@type'=>'Organization', '@id'=>$home.'#organization', 'name'=>$name, 'url'=>$home];
        $graph = [$organization];
        $route = SeoIndexing::routeName($request);
        if ($route === 'home') {
            $graph[] = ['@type'=>'WebSite', '@id'=>$home.'#website', 'name'=>$name, 'url'=>$home, 'publisher'=>['@id'=>$home.'#organization']];
        } else {
            $crumbs = [['@type'=>'ListItem','position'=>1,'name'=>$name,'item'=>$home]];
            if ($listing && in_array($route, ['marketplace.product','marketplace.project','marketplace.service','marketplace.freelance'], true)) {
                $crumbs[] = ['@type'=>'ListItem','position'=>2,'name'=>ucfirst($listing->type),'item'=>SeoIndexing::absolute('/search','type='.$listing->type)];
                $data = ['@type'=>$listing->type === 'product' ? 'Product' : 'Service', 'name'=>$listing->title,
                    'description'=>SeoIndexing::description($listing->description), 'url'=>$url];
                if ($image !== '') $data['image'] = $image;
                // Only publish a price when the real product has a visible regular price.
                $price = $listing->regular_price ?? $listing->price;
                if ($listing->type === 'product' && $price !== null && (float) $price >= 0 && preg_match('/^[A-Z]{3}$/D',(string)$listing->currency)) {
                    $data['offers'] = ['@type'=>'Offer','price'=>(string)$price,'priceCurrency'=>$listing->currency,'url'=>$url];
                }
                $graph[] = $data;
            }
            if ($entry && $route === 'content.show' && $entry->type === 'post') {
                $crumbs[] = ['@type'=>'ListItem','position'=>2,'name'=>'Blog','item'=>SeoIndexing::absolute('/blog')];
                $data = ['@type'=>'Article','headline'=>$title,'description'=>$description,'mainEntityOfPage'=>$url,'publisher'=>['@id'=>$home.'#organization']];
                if ($entry->published_at) $data['datePublished'] = $entry->published_at->toAtomString();
                if ($entry->updated_at) $data['dateModified'] = $entry->updated_at->toAtomString();
                if ($image !== '') $data['image'] = $image;
                if ($entry->author?->name) $data['author'] = ['@type'=>'Person','name'=>$entry->author->name];
                $graph[] = $data;
            }
            $crumbs[] = ['@type'=>'ListItem','position'=>count($crumbs)+1,'name'=>$title,'item'=>$url];
            $graph[] = ['@type'=>'BreadcrumbList','itemListElement'=>$crumbs];
        }
        return ['@context'=>'https://schema.org','@graph'=>$graph];
    }
}
