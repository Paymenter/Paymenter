<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedInclude;
use Spatie\QueryBuilder\Filters\FiltersExact;
use Spatie\QueryBuilder\QueryBuilder;
use Spatie\QueryBuilder\QueryBuilderRequest;

abstract class ApiController extends Controller
{
    const MAPPED_INCLUDES = [
        'assigned_to' => 'users',
        'category' => 'categories',
        'children' => 'categories',
        'coupon' => 'coupons',
        'invoice' => 'invoices',
        'items' => 'invoice_items',
        'messages' => 'ticket_messages',
        'attachments' => 'ticket_messages',
        'order' => 'orders',
        'parent' => 'categories',
        'product' => 'products',
        'products.plans.prices' => 'products',
        'role' => 'roles',
        'user' => 'users',
        'ticket' => 'tickets',
        'plans.prices' => 'products',
    ];

    protected function allowedIncludes($includes = []): array
    {
        // Check if user has permission to include the specified relationships
        $allowedIncludes = [];

        foreach ($includes as $include) {
            // Check if the include is mapped to a specific relation
            $relation = self::MAPPED_INCLUDES[$include] ?? $include;
            if (in_array('admin.' . $relation . '.view', request()->attributes->get('api_key_permissions', []))) {
                $allowedIncludes[] = AllowedInclude::relationship($include, $include === 'assigned_to' ? 'assignedTo' : $include);
            }
        }

        // JSON:API reads only the query string. Mirror Spatie's merged input, including permitted parent paths.
        if (request()->has('include')) {
            $requested = app(QueryBuilderRequest::class)->includes();
            abort_unless($requested->every(fn ($include) => is_string($include)), 400, 'Invalid include.');

            $allowedNames = collect($allowedIncludes)->collapse()->map(fn (AllowedInclude $include) => $include->getName());
            request()->query->set('include', $requested->intersect($allowedNames)->implode(','));
        }

        return $allowedIncludes;
    }

    protected function exactFilter(string $name): AllowedFilter
    {
        return AllowedFilter::callback($name, function (Builder $query, mixed $value, string $property) {
            if (is_array($value)) {
                foreach ($value as $key => $item) {
                    abort_if(is_array($item), 400, 'Exact filters require a flat list of values.');

                    // Spatie splits comma-separated values before converting boolean strings.
                    $value[$key] = match ($item) {
                        'true' => true,
                        'false' => false,
                        default => $item,
                    };
                }
            }

            (new FiltersExact)($query, $value, $property);
        });
    }

    protected function loadAllowedIncludes(Model $model, array $includes): Model
    {
        return QueryBuilder::for($model::class)
            ->allowedIncludes($this->allowedIncludes($includes))
            ->findOrFail($model->getKey());
    }

    /**
     * Return an HTTP/204 response for the API.
     */
    protected function returnNoContent(): Response
    {
        return new Response('', Response::HTTP_NO_CONTENT);
    }
}
