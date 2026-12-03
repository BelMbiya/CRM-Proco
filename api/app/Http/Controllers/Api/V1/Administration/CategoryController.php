<?php

namespace App\Http\Controllers\Api\V1\Administration;

use App\Http\Controllers\Controller;
use App\Http\Requests\Administration\ReorderCategoriesRequest;
use App\Http\Requests\Administration\StoreCategoryRequest;
use App\Http\Requests\Administration\SyncCategoryTeamsRequest;
use App\Http\Requests\Administration\UpdateCategoryRequest;
use App\Http\Resources\Administration\AdminCategoryResource;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\Tickets\CategoryManager;
use App\Services\Tickets\CategoryTeamLinker;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class CategoryController extends Controller
{
    /**
     * Arbre complet des catégories (actives et désactivées), avec leur nombre de tickets.
     */
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('manage', TicketCategory::class);

        $tree = TicketCategory::query()
            ->whereNull('parent_id')
            ->withCount('tickets')
            ->with(['teams', 'children' => fn (HasMany $children) => $children->withCount('tickets')->with(['parent', 'teams'])])
            ->orderBy('position')
            ->orderBy('name')
            ->get();

        return AdminCategoryResource::collection($tree);
    }

    /**
     * Créer une catégorie (racine, ou sous-catégorie avec `parent_id`), placée en fin de liste.
     */
    public function store(StoreCategoryRequest $request, CategoryManager $manager): AdminCategoryResource
    {
        $category = $manager->create($this->actor($request), $request->string('name')->toString(), $request->parent());

        return new AdminCategoryResource($category->load(['parent', 'teams']));
    }

    /**
     * Renommer, activer ou désactiver une catégorie.
     */
    public function update(UpdateCategoryRequest $request, CategoryManager $manager): AdminCategoryResource
    {
        $category = $manager->update($this->actor($request), $request->category(), $request->changes());

        return new AdminCategoryResource($category->load(['parent', 'teams'])->loadCount('tickets'));
    }

    /**
     * Réordonner les catégories d'un niveau (`parent_id` null = racines).
     */
    public function reorder(ReorderCategoriesRequest $request, CategoryManager $manager): AnonymousResourceCollection
    {
        $manager->reorder($this->actor($request), $request->parentId(), $request->ids());

        return AdminCategoryResource::collection(
            $request->siblingQuery()->with(['parent', 'teams'])->withCount('tickets')->orderBy('position')->get(),
        );
    }

    /**
     * Remplacer la liste des équipes rattachées (US-3.1 ; vide = héritée du parent ou ouverte à toutes).
     */
    public function syncTeams(SyncCategoryTeamsRequest $request, TicketCategory $category, CategoryTeamLinker $linker): AdminCategoryResource
    {
        $linked = $linker->syncTeamsOfCategory($this->actor($request), $category, $request->teamIds());

        return new AdminCategoryResource($linked->load(['parent', 'teams'])->loadCount('tickets'));
    }

    /**
     * Supprimer une catégorie jamais utilisée (409 sinon : la désactiver).
     */
    public function destroy(Request $request, TicketCategory $category, CategoryManager $manager): Response
    {
        Gate::authorize('manage', TicketCategory::class);

        $manager->delete($this->actor($request), $category);

        return response()->noContent();
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
