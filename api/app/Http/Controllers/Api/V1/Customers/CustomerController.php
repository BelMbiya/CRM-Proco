<?php

namespace App\Http\Controllers\Api\V1\Customers;

use App\Actions\Customers\CreateCustomer;
use App\Actions\Customers\UpdateCustomer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customers\IndexCustomersRequest;
use App\Http\Requests\Customers\LookupCustomerRequest;
use App\Http\Requests\Customers\StoreCustomerRequest;
use App\Http\Requests\Customers\UpdateCustomerRequest;
use App\Http\Resources\Customer\CustomerResource;
use App\Models\Customer;
use App\Models\User;
use App\Services\Customers\CustomerPhoneBook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class CustomerController extends Controller
{
    /**
     * Lister / rechercher les clients.
     *
     * `filter[search]` : nom, e-mail, ou numéro complet (tout format).
     */
    public function index(IndexCustomersRequest $request): AnonymousResourceCollection
    {
        return CustomerResource::collection(
            $request->toQuery()->build()->paginate($request->perPage())->withQueryString(),
        );
    }

    /**
     * Identifier l'appelant par son numéro.
     *
     * `data: null` si le numéro est inconnu : le front propose alors de créer la fiche.
     *
     * @response array{data: CustomerResource|null}
     */
    public function lookup(LookupCustomerRequest $request, CustomerPhoneBook $phoneBook): JsonResponse
    {
        $customer = $phoneBook->find($request->phone());

        return response()->json([
            'data' => $customer === null ? null : (new CustomerResource($customer->load('phones')))->resolve($request),
        ]);
    }

    /**
     * Créer une fiche client.
     */
    public function store(StoreCustomerRequest $request, CreateCustomer $createCustomer): CustomerResource
    {
        /** @var User $actor */
        $actor = $request->user();

        return new CustomerResource($createCustomer->handle($actor, $request->toData()));
    }

    /**
     * Afficher une fiche client.
     */
    public function show(Customer $customer): CustomerResource
    {
        Gate::authorize('view', $customer);

        return new CustomerResource($customer->load('phones'));
    }

    /**
     * Modifier une fiche client (`phones` remplace la liste complète).
     */
    public function update(UpdateCustomerRequest $request, Customer $customer, UpdateCustomer $updateCustomer): CustomerResource
    {
        /** @var User $actor */
        $actor = $request->user();

        return new CustomerResource($updateCustomer->handle($actor, $customer, $request->toData()));
    }
}
