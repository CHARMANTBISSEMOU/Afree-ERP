<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class PapeterieRecetteSeeder extends Seeder
{
    private const ORGANIZATION_KEY = 'recette-papeterie-centre';

    public function run(): void
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();
        if (!app()->isLocal() || $connection->getDriverName() !== 'pgsql'
            || !in_array($connection->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)
            || !preg_match('/^afree_[a-z0-9_]*(?:_demo|_recette|_test)$/D', $database)) {
            throw new RuntimeException('Ce jeu exige une base PostgreSQL locale dédiée à la recette.');
        }

        $connection->transaction(function () use ($connection, $database): void {
            $target = $connection->selectOne('select current_database() as name, host(inet_server_addr()) as address');
            if ($target->name !== $database || !in_array($target->address, ['127.0.0.1', '::1'], true)) {
                throw new RuntimeException('La connexion effective ne correspond pas à la base locale de recette.');
            }
            $organizationId = $connection->table('base_organizations')
                ->where('key', self::ORGANIZATION_KEY)->lockForUpdate()->value('id');
            if ($organizationId === null) {
                throw new RuntimeException('Créez d’abord l’organisation fictive recette-papeterie-centre.');
            }

            $add = function (string $table, array $key, array $data) use ($connection, $organizationId): string {
                $key['organization_id'] = $organizationId;
                $id = $connection->table($table)->where($key)->value('id');
                if ($id !== null) {
                    return (string) $id;
                }
                $id = (string) Str::uuid();
                $connection->table($table)->insert($key + $data + [
                    'id' => $id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                return $id;
            };

            $school = $add('partners_partners', ['reference' => 'REC-ECOLE'], [
                'name' => 'École des Colibris (recette)', 'is_customer' => true,
                'email' => 'ecole@example.invalid',
            ]);
            $add('partners_partners', ['reference' => 'REC-FOURN'], [
                'name' => 'Papier des Rives (recette)', 'is_supplier' => true,
                'email' => 'fournisseur@example.invalid',
            ]);
            $unit = $add('catalog_units', ['code' => 'REC-PC'], ['name' => 'Pièce (recette)']);
            $book = $add('catalog_products', ['sku' => 'REC-CAHIER'], [
                'name' => 'Cahier 96 pages (recette)', 'type' => 'stockable', 'unit_id' => $unit,
                'currency' => 'XAF', 'standard_price' => '1000.00',
            ]);
            $add('catalog_products', ['sku' => 'REC-RAMETTE'], [
                'name' => 'Ramette A4 500 feuilles (recette)', 'type' => 'stockable', 'unit_id' => $unit,
                'currency' => 'XAF', 'standard_price' => '3500.00',
            ]);
            $add('catalog_products', ['sku' => 'REC-RELIURE'], [
                'name' => 'Reliure de dossier (recette)', 'type' => 'service', 'unit_id' => $unit,
                'currency' => 'XAF', 'standard_price' => '1500.00',
            ]);
            $priceList = $add('catalog_price_lists', ['name' => 'Écoles (recette)'], ['priority' => 1]);
            $add('catalog_price_list_items', [
                'price_list_id' => $priceList, 'product_id' => $book, 'customer_id' => $school,
                'min_qty' => '10.000',
            ], ['unit_price' => '900.00']);
            $add('crm_leads', ['email' => 'prospect@example.invalid'], [
                'name' => 'École des Lucioles (recette)', 'need' => 'Fournitures pour une classe.',
            ]);
        });
    }
}
