<?php

namespace App\Http\Controllers\Repositories\Survey;

use App\Http\Controllers\Controller;
use App\Models\M_CrSurvey;
use Illuminate\Http\Request;

class SurveyRepository implements SurveyInterface
{
    protected $surveyEntity;

    function __construct(M_CrSurvey $surveyEntity)
    {
        $this->surveyEntity = $surveyEntity;
    }

    // function getListSurveyByMcf($request)
    // {
    //     $getUserId = $request->user()->id;
    //     $getUserPosition = $request->user()->position;

    //     if ($getUserPosition != 'HO') {
    //         $query = $this->surveyEntity->with('survey_approval')
    //             ->where('created_by', $getUserId)
    //             ->whereNull('deleted_at')
    //             ->orderBy('created_at', 'desc')
    //             ->get();
    //     } else {
    //         $query = $this->surveyEntity->with('survey_approval')
    //             ->whereNull('deleted_at')
    //             ->orderBy('created_at', 'desc')
    //             ->get();
    //     }


    //     return $query;
    // }

    function getListSurveyByMcf($request)
    {
        $user = $request->user();

        return $this->surveyEntity->with('survey_approval')
            ->when($user->position != 'HO', fn($q) => $q->where('created_by', $user->id))
            ->where('created_at', '>=', now()->subMonthsNoOverflow(3)->startOfDay())
            ->whereNull('deleted_at')
            ->orderBy('created_at', 'desc')
            ->get();
    }

    function getDetailSurvey($id)
    {
        $query = $this->surveyEntity
            ->with([
                'survey_approval',
                'cr_guarante_vehicle',
                'cr_survey_document'
            ])
            ->where('id', $id)
            ->whereNull('deleted_at')
            ->get();

        return $query;
    }
}
