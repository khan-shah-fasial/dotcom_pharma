<?php

namespace App\Http\Controllers;

use App\Http\Requests\ZoneRequest;
use App\Models\Country;
use App\Models\Zone;
use App\Support\MasterGuard;


class ZoneController extends Controller
{
    public function __construct()
    {
        // Staff Permission Check
        $this->middleware(['permission:manage_zones'])->only('index', 'create', 'edit', 'destroy');
    }

    public function index()
    {
        $zones = Zone::latest()->paginate(10);
        return view('backend.setup_configurations.zones.index', compact('zones'));
    }


    public function create()
    {
        $countries = Country::where('status', 1)->where('zone_id', 0)->get();
        return view('backend.setup_configurations.zones.create', compact('countries'));
    }


    public function store(ZoneRequest $request)
    {
        $zone = Zone::create($request->only(['name', 'status']));

        foreach ($request->country_id as $val) {
            Country::where('id', $val)->update(['zone_id' => $zone->id]);
        }

        flash(translate('Zone has been created successfully'))->success();
        return redirect()->route('zones.index');
    }

    public function edit(Zone $zone)
    {
        $countries = Country::where('status', 1)
            ->where(function ($query) use ($zone) {
                $query->where('zone_id', 0)
                    ->orWhere('zone_id', $zone->id);
            })
            ->get();
        return view('backend.setup_configurations.zones.edit', compact('countries', 'zone'));
    }


    public function update(ZoneRequest $request, Zone $zone)
    {
        $zone->update($request->only(['name']));

        Country::where('zone_id', $zone->id)->update(['zone_id' => 0]);
        foreach ($request->country_id as $val) {
            Country::where('id', $val)->update(['zone_id' => $zone->id]);
        }

        flash(translate('Zone has been update successfully'))->success();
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
        $zone = Zone::findOrFail($id);

        // Deleting used to move its countries to "no zone" silently, which drops
        // them out of carrier shipping prices. Ask for them to be moved first.
        $inUse = MasterGuard::usage([
            'countries' => [translate('countries'), fn ($query) => $query->where('zone_id', $zone->id)],
            'carrier_range_prices' => [translate('carrier prices'), fn ($query) => $query->where('zone_id', $zone->id)],
        ]);
        if ($inUse !== []) {
            flash(translate('This zone is still in use and was not deleted') . ': ' . implode(', ', $inUse) . '. ' . translate('Move its countries to another zone first.'))->error();
            return back();
        }

        Zone::destroy($id);

        flash(translate('Zone has been deleted successfully'))->success();
        return redirect()->route('zones.index');
    }
}
