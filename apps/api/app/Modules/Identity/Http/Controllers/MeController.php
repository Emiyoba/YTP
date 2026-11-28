<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Http\Resources\MeResource;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MeController extends Controller
{
    public function show(Request $request): MeResource
    {
        return new MeResource($request->user());
    }

    /** Remembers the workspace the user last switched to (authorised ones only). */
    public function switchWorkspace(Request $request): MeResource
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'workspace' => ['required', 'string', Rule::in($user->workspaces()->all())],
        ], [
            'workspace.in' => 'You do not have access to that workspace.',
        ]);

        $user->forceFill(['active_workspace' => $data['workspace']])->save();

        return new MeResource($user);
    }
}
