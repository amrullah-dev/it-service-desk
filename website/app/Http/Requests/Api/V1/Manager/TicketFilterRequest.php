<?php

namespace App\Http\Requests\Api\V1\Manager;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Manager\TicketFilterRequest as WebTicketFilterRequest;

/**
 * Query string monitoring tiket Manager lewat API (MCP tool monitoring_tiket):
 * ?q=&status=&priority=&category_id=&technician=(id|none)&per_page=&page=
 *
 * Aturan filter diwarisi dari halaman monitoring website; API menambah per_page dan page.
 */
class TicketFilterRequest extends WebTicketFilterRequest
{
    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.ApiController::MAX_PER_PAGE],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
    }

    /**
     * Filter untuk ManagerTicketSearch (tanpa per_page/page).
     *
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return $this->safe()->except(['per_page', 'page']);
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? ApiController::DEFAULT_PER_PAGE);
    }
}
