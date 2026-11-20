<?php

namespace Database\Seeders;

use App\Models\TicketCategory;
use Illuminate\Database\Seeder;

/**
 * Catégories génériques de plaintes, modifiables ensuite par l'administration (US-1.9).
 * Idempotent : relancer le seed ne crée aucun doublon et ne touche pas aux catégories renommées.
 *
 * Usage : php artisan db:seed --class=TicketCategorySeeder
 */
class TicketCategorySeeder extends Seeder
{
    /** @var array<string, list<string>> */
    private const TREE = [
        'Facturation' => ['Montant contesté', 'Double prélèvement', 'Remboursement', 'Facture non reçue'],
        'Service et réseau' => ['Coupure de service', 'Lenteur ou qualité', 'Activation'],
        'Commande et livraison' => ['Retard de livraison', 'Produit endommagé', 'Erreur de commande'],
        'Compte client' => ['Modification des informations', 'Accès au compte', 'Résiliation'],
        'Accueil et relation' => ['Temps d\'attente', 'Comportement d\'un agent', 'Information erronée'],
        'Autre' => [],
    ];

    public function run(): void
    {
        $position = 0;

        foreach (self::TREE as $root => $children) {
            $parent = TicketCategory::query()->firstOrCreate(
                ['parent_id' => null, 'name' => $root],
                ['position' => $position++],
            );

            foreach ($children as $index => $child) {
                TicketCategory::query()->firstOrCreate(
                    ['parent_id' => $parent->id, 'name' => $child],
                    ['position' => $index],
                );
            }
        }
    }
}
