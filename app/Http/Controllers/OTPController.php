<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\OtpConfiguration;

class OTPController extends Controller
{
    public function __construct() {
        // Staff Permission Check
        $this->middleware(['permission:otp_configurations'])->only('configure_index');
        $this->middleware(['permission:otp_configurations'])->only('updateActivationSettings', 'update_credentials');
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function configure_index()
    {
        $otp_configurations = OtpConfiguration::all();
        return view('backend.otp_systems.configurations.index', compact('otp_configurations'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function updateActivationSettings(Request $request)
    {
        $otp_configuration = OtpConfiguration::where('type', $request->type)->first();
        if($otp_configuration!=null){
            $otp_configuration->value = $request->value;
            $otp_configuration->save();
        }
        else{
            $otp_configuration = new OtpConfiguration;
            $otp_configuration->type = $request->type;
            $otp_configuration->value = $request->value;
            $otp_configuration->save();
        }
        if($request->value == 1){
            OtpConfiguration::where('id','!=', $otp_configuration->id)
                        ->where('value', 1)
                        ->update(['value' => 0 ]);
        }
        return '1';
    }

    /**
     * Update the specified resource in .env
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function update_credentials(Request $request)
    {
        foreach ($request->types as $key => $type) {
                $this->overWriteEnvFile($type, $request[$type]);
        }

        flash("Settings updated successfully")->success();
        return back();
    }

    /**
    *.env file overwrite
    */
    public function overWriteEnvFile($type, $val)
    {
        // Only keys the settings pages own; one line, no injected lines.
        return \App\Support\EnvFile::set((string) $type, $val);
    }
}
