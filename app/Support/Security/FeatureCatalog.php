<?php

namespace App\Support\Security;

use App\Models\FeatureFlag;
use Illuminate\Support\Facades\Route;

/**
 * Explicit inventory of existing, reviewed backend gates. Not an exhaustive
 * scan of every route, nor a permission grant. These flags remain global.
 */
final class FeatureCatalog
{
    private const COVERAGE = [
        'registration'=>[
            'category'=>'Access & onboarding','risk'=>'High impact',
            'off'=>'Public registration and new Google/LinkedIn account completion are unavailable. Existing login and password recovery are separate.',
            'scope'=>'Registration only; does not disable existing authentication or administrator user management.',
            'routes'=>[
                ['register','GET','Auth\\AuthController@register','Registration page'],
                ['register.store','POST','Auth\\AuthController@store','Registration submission'],
                ['social.google.registration','GET','Auth\\SocialGoogleRegistrationController@show','Google new-account form'],
                ['social.google.registration.store','POST','Auth\\SocialGoogleRegistrationController@store','Google new-account completion'],
                ['social.callback','GET','Auth\\SocialAuthController@callback','Conditional new-account branch'],
                ['social.linkedin.continue','GET','Auth\\SocialLinkedInController@show','Conditional new-account continuation'],
                ['social.linkedin.store','POST','Auth\\SocialLinkedInController@store','Conditional new-account completion'],
            ],
        ],
        'creator_submissions'=>[
            'category'=>'Creator operations','risk'=>'High impact',
            'off'=>'New creator listings/products and editing those records are denied with HTTP 403 on the covered actions.',
            'scope'=>'Creator listing and product create/edit only; not customer job posting, administrator managed editing, or all studio actions.',
            'routes'=>[
                ['studio.listings.store','POST','Creator\\ListingController@store','Create listing'],
                ['studio.listings.update','PATCH','Creator\\ListingController@update','Edit listing'],
                ['studio.products.store','POST','Creator\\ProductController@store','Create product'],
                ['studio.products.update','PATCH','Creator\\ProductController@update','Edit product'],
            ],
        ],
        'marketplace_search'=>[
            'category'=>'Discovery & SEO','risk'=>'High impact',
            'off'=>'The public marketplace search endpoint returns HTTP 404. This affects discovery and may affect indexing; use a short, planned window.',
            'scope'=>'Public marketplace search only; not a site-wide maintenance mode, delisting operation, or SEO override.',
            'routes'=>[
                ['marketplace.search','GET','Marketplace\\ListingController@search','Search and filtered discovery'],
            ],
        ],
    ];

    public static function entries(): array
    {
        $entries=[];
        foreach (FeatureFlag::AVAILABLE as $key=>$info) {
            $details=self::COVERAGE[$key]??['category'=>'Other','risk'=>'Review scope','off'=>'Review existing backend behavior.','scope'=>'Not reviewed in this inventory.','routes'=>[]];
            $entries[$key]=$info+$details;
        }
        return $entries;
    }

    public static function audit(): array
    {
        $result=[];
        foreach (self::entries() as $key=>$info) {
            foreach ($info['routes'] as [$name,$method,$controller,$purpose]) {
                $route=Route::getRoutes()->getByName($name);
                $match=$route && in_array($method,$route->methods(),true)
                    && $route->getActionName()==='App\\Http\\Controllers\\'.$controller;
                $result[]=['key'=>$key,'name'=>$name,'method'=>$method,'path'=>$route?->uri()??'Not registered',
                    'purpose'=>$purpose,'matched'=>(bool)$match];
            }
        }
        return $result;
    }
}
