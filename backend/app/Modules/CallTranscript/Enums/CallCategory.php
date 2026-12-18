<?php

namespace App\Modules\CallTranscript\Enums;

enum CallCategory: string
{
    case FacilityReport = 'facility_report';
    case Information = 'information';
    case ComplaintOther = 'complaint_other';
    case NotRelevant = 'not_relevant';
}
