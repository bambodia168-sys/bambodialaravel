<?php
namespace Tests\Support;

/** Test-only boundary doubles. Never loaded by application bootstrap or deployment. */
final class Phase7GFixtureGrant
{
    public function __construct(private array $scopes) {}
    public function allows(string $scope): bool {return in_array($scope,$this->scopes,true);}
}
final class Phase7GFixtureResource
{
    public static function issuer(): string {return 'https://bambodia.com';}
}
// The only missing legacy dependency needed by discovery is this enum.
// Its values are copied from the exact matching connected list/get tool schemas.
final class Phase7GFixtureLegacyEntities
{
    public const ENTITIES=['product','project','service','freelance','job','post','page','policy','profile','media','seo','social','audit'];
}
foreach([
    'App\Support\Mcp\McpAccessGrant'=>Phase7GFixtureGrant::class,
    'App\Support\Mcp\McpResource'=>Phase7GFixtureResource::class,
    'App\Support\Mcp\BambodiaTools'=>Phase7GFixtureLegacyEntities::class,
] as $target=>$source){
    if(class_exists($target))throw new \RuntimeException('Actual OAuth runtime present: replace boundary fixture with real authenticated integration tests.');
    class_alias($source,$target);
}
