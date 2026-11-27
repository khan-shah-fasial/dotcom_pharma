<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\GroupTranslation;
use App\Models\Product;
use App\Models\TaxMaster;
use App\Support\MasterGuard;
use App\Utility\GroupUtility;
use Cache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GroupController extends Controller
{
    public function __construct()
    {
        // Reuse category permissions for managing groups
        $this->middleware(['permission:view_product_categories'])->only('index');
        $this->middleware(['permission:add_product_category'])->only('create');
        $this->middleware(['permission:edit_product_category'])->only('edit');
        $this->middleware(['permission:delete_product_category'])->only('destroy');
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $allowedSorts = ['name', 'parent', 'order_level', 'level', 'banner', 'icon', 'cover_image', 'featured', 'commision_rate'];
        $sortBy = $request->get('sort_by', 'order_level');
        if (!in_array($sortBy, $allowedSorts, true)) {
            $sortBy = 'order_level';
        }
        $sortDir = strtolower((string) $request->get('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $filters = [
            'name' => trim((string) $request->get('name', $request->get('search', ''))),
            'parent' => trim((string) $request->get('parent', '')),
            'order_level_from' => $request->get('order_level_from'),
            'order_level_to' => $request->get('order_level_to'),
            'level_from' => $request->get('level_from'),
            'level_to' => $request->get('level_to'),
            'featured' => (string) $request->get('featured', ''),
            'banner' => (string) $request->get('banner', ''),
            'icon' => (string) $request->get('icon', ''),
            'cover_image' => (string) $request->get('cover_image', ''),
            'commission_from' => $request->get('commission_from'),
            'commission_to' => $request->get('commission_to'),
        ];

        $groups = Group::query()->with('parentGroup');

        if ($filters['name'] !== '') {
            $name = $filters['name'];
            $groups->where('groups.name', 'like', '%' . $name . '%');
        }
        if ($filters['parent'] !== '') {
            $parent = $filters['parent'];
            $groups->whereHas('parentGroup', function ($query) use ($parent) {
                $query->where('name', 'like', '%' . $parent . '%');
            });
        }

        $this->applyGroupRange($groups, 'groups.order_level', $filters['order_level_from'], $filters['order_level_to']);
        $this->applyGroupRange($groups, 'groups.level', $filters['level_from'], $filters['level_to']);
        $this->applyGroupRange($groups, 'groups.commision_rate', $filters['commission_from'], $filters['commission_to']);

        if (in_array($filters['featured'], ['0', '1'], true)) {
            $groups->where('groups.featured', (int) $filters['featured']);
        }
        foreach (['banner', 'icon', 'cover_image'] as $imageColumn) {
            $this->applyGroupPresence($groups, 'groups.' . $imageColumn, $filters[$imageColumn]);
        }

        if ($sortBy === 'parent') {
            $groups->leftJoin('groups as parent_groups', 'parent_groups.id', '=', 'groups.parent_id')
                ->select('groups.*')
                ->orderBy('parent_groups.name', $sortDir);
        } else {
            $groups->orderBy('groups.' . $sortBy, $sortDir);
        }
        $groups->orderBy('groups.id', 'desc');

        $groups = $groups->paginate(15)->appends($request->query());

        return view('backend.product.groups.index', compact('groups', 'sortBy', 'sortDir', 'filters'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $groups = Group::where('parent_id', 0)
            ->where('digital', 0)
            ->with('childrenGroups')
            ->get();

        return view('backend.product.groups.create', compact('groups'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        if ($error = $this->formError($request)) {
            flash($error)->error();
            return back()->withInput();
        }

        $slug = MasterGuard::resolveSlug('groups', $request->slug, (string) $request->name);
        if ($slug === null) {
            flash(translate('This slug is already used by another group'))->error();
            return back()->withInput();
        }

        $group = new Group;
        $group->name = trim((string) $request->name);
        $group->order_level = 0;
        if ($request->order_level != null) {
            $group->order_level = $request->order_level;
        }
        $group->digital = $request->digital;
        $group->banner = $request->banner;
        $group->icon = $request->icon;
        $group->cover_image = $request->cover_image;
        $group->meta_title = $request->meta_title;
        $group->meta_description = $request->meta_description;

        if ((int) $request->parent_id > 0) {
            $group->parent_id = (int) $request->parent_id;

            $parent = Group::find($group->parent_id);
            $group->level = $parent->level + 1;
        }

        $group->slug = $slug;
        if ($request->commision_rate != null) {
            $group->commision_rate = $request->commision_rate;
        }

        $group->save();

        $group_translation = GroupTranslation::firstOrNew(['lang' => env('DEFAULT_LANGUAGE'), 'group_id' => $group->id]);
        $group_translation->name = trim((string) $request->name);
        $group_translation->save();

        flash(translate('Group has been inserted successfully'))->success();
        return redirect()->route('groups.index');
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit(Request $request, $id)
    {
        $lang = $request->lang;
        $group = Group::findOrFail($id);
        $groups = Group::where('parent_id', 0)
            ->where('digital', $group->digital)
            ->with(['childrenGroups' => function ($query) use ($group) {
                $query->whereNotIn('id', GroupUtility::children_ids($group->id, true))
                    ->where('id', '!=', $group->id);
            }])
            ->orderBy('name', 'asc')
            ->get();

        return view('backend.product.groups.edit', compact('group', 'groups', 'lang'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $group = Group::findOrFail($id);
        if ($error = $this->formError($request, $group)) {
            flash($error)->error();
            return back()->withInput();
        }

        $slug = MasterGuard::resolveSlug('groups', $request->slug, (string) $request->name, $group->id);
        if ($slug === null) {
            flash(translate('This slug is already used by another group'))->error();
            return back()->withInput();
        }

        if ($request->lang == env("DEFAULT_LANGUAGE")) {
            $group->name = trim((string) $request->name);
        }
        if ($request->order_level != null) {
            $group->order_level = $request->order_level;
        }
        $group->digital = $request->digital;
        $group->banner = $request->banner;
        $group->icon = $request->icon;
        $group->cover_image = $request->cover_image;
        $group->meta_title = $request->meta_title;
        $group->meta_description = $request->meta_description;

        $previous_level = $group->level;

        if ((int) $request->parent_id > 0) {
            $group->parent_id = (int) $request->parent_id;

            $parent = Group::find($group->parent_id);
            $group->level = $parent->level + 1;
        } else {
            $group->parent_id = 0;
            $group->level = 0;
        }

        $group->slug = $slug;

        if ($request->commision_rate != null) {
            $group->commision_rate = $request->commision_rate;
        }

        $group->save();

        GroupUtility::update_child_level($group->id);

        $group_translation = GroupTranslation::firstOrNew(['lang' => $request->lang, 'group_id' => $group->id]);
        $group_translation->name = trim((string) $request->name);
        $group_translation->save();

        Cache::forget('featured_groups');
        flash(translate('Group has been updated successfully'))->success();
        return back();
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $group = Group::findOrFail($id);

        // Products, discounts and tax rules point at groups by id. Deleting
        // one still in use left those rows pointing at nothing.
        $inUse = $this->groupUsage($group);
        if ($inUse !== []) {
            flash(translate('This group is still in use and was not deleted') . ': ' . implode(', ', $inUse) . '.')->error();
            return redirect()->route('groups.index');
        }

        foreach ($group->group_translations as $group_translation) {
            $group_translation->delete();
        }

        GroupUtility::delete_group($id);
        Cache::forget('featured_groups');

        flash(translate('Group has been deleted successfully'))->success();
        return redirect()->route('groups.index');
    }

    private function formError(Request $request, ?Group $group = null): ?string
    {
        $name = trim((string) $request->name);
        if ($name === '') {
            return translate('Group name is required');
        }
        if (mb_strlen($name) > 50) {
            return translate('Group name can be at most 50 characters');
        }
        if (!MasterGuard::wholeNumberOrBlank($request->order_level)) {
            return translate('Ordering number must be a whole number of 0 or more');
        }
        if (!MasterGuard::percentOrBlank($request->commision_rate)) {
            return translate('Commission rate must be between 0 and 100');
        }

        $parentId = (int) ($request->parent_id ?? 0);
        if ($parentId > 0) {
            if (!Group::whereKey($parentId)->exists()) {
                return translate('The selected parent group no longer exists');
            }
            if ($group && ($parentId === (int) $group->id || in_array($parentId, GroupUtility::children_ids($group->id)))) {
                return translate('A group cannot be placed under itself or one of its own sub groups');
            }
        }

        if (!$group || $request->lang == env('DEFAULT_LANGUAGE')) {
            $duplicate = Group::where('parent_id', $parentId)
                ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($name)])
                ->when($group, fn ($query) => $query->where('id', '!=', $group->id))
                ->exists();
            if ($duplicate) {
                return translate('A group with this name already exists under the same parent');
            }
        }

        return null;
    }

    private function groupUsage(Group $group): array
    {
        $id = (int) $group->id;
        $usage = MasterGuard::usage([
            'products' => [translate('products'), fn ($query) => $query->where('group_id', $id)],
            'product_groups' => [translate('product group links'), fn ($query) => $query->where('group_id', $id)
                ->whereExists(fn ($exists) => $exists->select(DB::raw(1))->from('products')->whereColumn('products.id', 'product_groups.product_id'))],
            'discount_masters' => [translate('discount rows'), fn ($query) => $query->where('group_id', $id)],
        ]);

        $taxRows = TaxMaster::countAppliedTo('group', $id);
        if ($taxRows > 0) {
            $usage[] = $taxRows . ' ' . translate('tax master rows');
        }

        return $usage;
    }

    public function updateFeatured(Request $request)
    {
        $group = Group::findOrFail($request->id);
        $group->featured = $request->status;
        $group->save();
        Cache::forget('featured_groups');
        return 1;
    }

    public function groupsByType(Request $request)
    {
        $groups = Group::where('parent_id', 0)
            ->where('digital', $request->digital)
            ->with('childrenGroups')
            ->get();

        return view('backend.product.groups.groups_option', compact('groups'));
    }

    private function applyGroupRange($query, string $column, $from, $to): void
    {
        $fromFilled = $from !== null && $from !== '';
        $toFilled = $to !== null && $to !== '';
        if ($fromFilled && $toFilled && is_numeric($from) && is_numeric($to) && (float) $from > (float) $to) {
            [$from, $to] = [$to, $from];
        }
        if ($fromFilled && is_numeric($from)) {
            $query->where($column, '>=', $from);
        }
        if ($toFilled && is_numeric($to)) {
            $query->where($column, '<=', $to);
        }
    }

    private function applyGroupPresence($query, string $column, string $value): void
    {
        if ($value === '1') {
            $query->whereNotNull($column)->where($column, '!=', '');
        } elseif ($value === '0') {
            $query->where(function ($inner) use ($column) {
                $inner->whereNull($column)->orWhere($column, '');
            });
        }
    }
}
