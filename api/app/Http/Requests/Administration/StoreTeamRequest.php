<?php

namespace App\Http\Requests\Administration;

class StoreTeamRequest extends TeamRequest
{
    protected function presence(): string
    {
        return 'required';
    }
}
