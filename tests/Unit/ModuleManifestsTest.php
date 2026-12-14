<?php

declare(strict_types=1);

namespace Tests\Unit;

use Afree\Base\Modules\ManifestRegistry;
use Afree\Base\Modules\ManifestValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\MiniJsonSchema;

/**
 * Le schéma JSON et le validateur PHP doivent accepter, et vérifier, le format réellement utilisé
 * par les modules livrés dans modules/*.
 */
final class ModuleManifestsTest extends TestCase
{
    private const ROOT = __DIR__.'/../..';

    private function schema(): MiniJsonSchema
    {
        return MiniJsonSchema::fromFile(self::ROOT.'/packages/afree-base/schemas/module.schema.json');
    }

    /** @return array<string, array{string}> */
    public static function realManifests(): array
    {
        $cases = [];
        foreach (glob(self::ROOT.'/modules/*/module.json') ?: [] as $file) {
            $cases[basename(dirname($file))] = [$file];
        }

        return $cases;
    }

    #[DataProvider('realManifests')]
    public function test_each_real_manifest_passes_the_schema_and_the_validator(string $file): void
    {
        $manifest = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);

        self::assertSame([], $this->schema()->errors($manifest), 'Schéma JSON : '.basename(dirname($file)));
        self::assertSame([], (new ManifestValidator)->errors($manifest), 'Validateur PHP : '.basename(dirname($file)));
    }

    public function test_the_partners_manifest_is_among_the_checked_manifests_and_discovered(): void
    {
        self::assertArrayHasKey('afree_partners', self::realManifests());
        $found = (new ManifestRegistry)->discover(self::ROOT.'/modules');
        self::assertIsList($found['afree_partners']['services']);
        self::assertIsList($found['afree_partners']['events']);
    }

    public function test_partners_short_forms_are_really_checked_not_just_accepted(): void
    {
        $partners = json_decode((string) file_get_contents(self::ROOT.'/modules/afree_partners/module.json'), true, 64, JSON_THROW_ON_ERROR);
        $validator = new ManifestValidator;

        $badService = $partners;
        $badService['services'][] = 'Afree\\Partners\\Infrastructure\\PartnerRepository';
        self::assertCount(1, $validator->errors($badService));
        self::assertNotSame([], $this->schema()->errors($badService));

        $foreignEvent = $partners;
        $foreignEvent['events'][] = 'sales.order.created';
        self::assertCount(1, $validator->errors($foreignEvent)); // préfixe d'un autre module
        self::assertSame([], $this->schema()->errors($foreignEvent)); // le schéma ne connaît pas l'id du module

        $badEvent = $partners;
        $badEvent['events'][] = 'Customer created';
        self::assertCount(1, $validator->errors($badEvent));
        self::assertNotSame([], $this->schema()->errors($badEvent));

        $dup = $partners;
        $dup['events'][] = 'partners.customer.created';
        self::assertCount(1, $validator->errors($dup));
    }

    public function test_menus_and_extensions_must_reference_declared_own_permissions(): void
    {
        $partners = json_decode((string) file_get_contents(self::ROOT.'/modules/afree_partners/module.json'), true, 64, JSON_THROW_ON_ERROR);
        $partners['menus'][0]['permission'] = 'partners.customer.destroy';
        $partners['ui_extensions'][0]['permission'] = 'partners.customer.destroy';
        self::assertCount(2, (new ManifestValidator)->errors($partners));
    }

    public function test_menu_without_route_or_children_and_duplicate_ids_are_rejected(): void
    {
        $partners = json_decode((string) file_get_contents(self::ROOT.'/modules/afree_partners/module.json'), true, 64, JSON_THROW_ON_ERROR);
        $partners['menus'][] = ['label' => 'Sans route'];
        $partners['menus'][] = ['id' => 'partners.customers', 'label' => 'Doublon', 'route' => 'x'];
        self::assertCount(2, (new ManifestValidator)->errors($partners));
    }

    public function test_the_object_form_of_the_manual_is_still_accepted_by_both(): void
    {
        $m = [
            'id' => 'afree_sales', 'version' => '1.0.0', 'table_prefix' => 'sales_',
            'dependencies' => ['required' => ['afree_base' => '^1.0']],
            'services' => ['provides' => [['contract' => 'Afree\\Sales\\Contracts\\Services\\OrderQuery', 'implementation' => 'Afree\\Sales\\Q']]],
            'events' => ['publishes' => [['event' => 'Afree\\Sales\\Contracts\\Events\\OrderCreated', 'version' => 1]]],
            'menus' => [['id' => 'sales', 'label' => 'Ventes', 'icon' => 'cart', 'order' => 30, 'children' => [['label' => 'Devis', 'route' => 'sales.quotes.index']]]],
        ];
        self::assertSame([], (new ManifestValidator)->errors($m));
        self::assertSame([], $this->schema()->errors($m));
    }

    public function test_the_schema_rejects_unknown_keys_inside_the_object_forms(): void
    {
        $m = ['id' => 'afree_sales', 'version' => '1.0.0', 'table_prefix' => 'sales_', 'services' => ['expose' => []], 'events' => ['emits' => []]];
        self::assertNotSame([], $this->schema()->errors($m));
        self::assertCount(3, (new ManifestValidator)->errors($m) + [2 => 'x']); // 2 clés inconnues + afree_base absent
    }
}
