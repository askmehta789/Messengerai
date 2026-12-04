<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\Page;
use App\Models\User;
use Illuminate\Http\Request;

/** Admins organise sales people into groups: a shared set of pages and one AI on/off switch. */
class GroupController extends Controller
{
    public function index()
    {
        return view('groups.index', [
            'groups' => Group::withCount('users')->with(['pages:id,name,picture_url,group_id', 'users:id,name'])->orderBy('name')->get(),
            'pages' => Page::with('group:id,name')->orderBy('name')->get(['id', 'name', 'picture_url', 'group_id']),
            'agents' => User::where('role', 'agent')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $group = Group::create(['name' => $data['name']]);
        $group->users()->sync($data['users'] ?? []);
        Page::whereIn('id', $data['pages'] ?? [])->update(['group_id' => $group->id]);

        return redirect()->route('groups.index')->with('status', "Created {$group->name}.");
    }

    public function edit(Group $group)
    {
        return view('groups.edit', [
            'group' => $group->load('users:id', 'pages:id,group_id'),
            'pages' => Page::with('group:id,name')->orderBy('name')->get(['id', 'name', 'picture_url', 'group_id']),
            'agents' => User::where('role', 'agent')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Group $group)
    {
        $data = $this->validated($request, $group);

        $group->update(['name' => $data['name']]);
        $group->users()->sync($data['users'] ?? []);
        Page::where('group_id', $group->id)->whereNotIn('id', $data['pages'] ?? [])->update(['group_id' => null]);
        Page::whereIn('id', $data['pages'] ?? [])->update(['group_id' => $group->id]);

        return redirect()->route('groups.index')->with('status', "Saved {$group->name}.");
    }

    /** Quick on/off switch from the groups list. A real checkbox: absent means off. */
    public function toggleAi(Request $request, Group $group)
    {
        $data = ['ai_enabled' => $request->boolean('ai_enabled')];
        $group->update($data);

        return back()->with('status', 'Turned AI '.($data['ai_enabled'] ? 'on' : 'off')." for {$group->name}.");
    }

    public function destroy(Group $group)
    {
        $name = $group->name;
        Page::where('group_id', $group->id)->update(['group_id' => null]);
        $group->delete();

        return redirect()->route('groups.index')->with('status', "Removed {$name}. Its pages are unassigned, not deleted.");
    }

    private function validated(Request $request, ?Group $group = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'pages' => ['array'],
            'pages.*' => ['integer', 'exists:pages,id'],
            'users' => ['array'],
            'users.*' => ['integer', 'exists:users,id'],
        ]);
    }
}
