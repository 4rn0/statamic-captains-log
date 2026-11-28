<?php

namespace Arnohoogma\StatamicCaptainsLog\Http\Controllers;

use Arnohoogma\StatamicCaptainsLog\Settings;
use Illuminate\Http\Request;
use Statamic\CP\PublishForm;
use Statamic\Http\Controllers\CP\CpController;

class CaptainsLogController extends CpController
{

    public function index(Request $request)
    {

        return PublishForm::make(Settings::blueprint())
            ->asConfig()
            ->title("Captain's Log")
            ->values(Settings::all())
            ->submittingTo(cp_route('utilities.captains-log.update'));

    }

    public function update(Request $request)
    {

        $fields = Settings::blueprint()->fields()->addValues($request->all());

        $fields->validate();

        Settings::save($fields->process()->values()->all());

        return response()->json(['saved' => true]);

    }

}
