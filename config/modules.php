<?php

declare(strict_types=1);

// Enabled modules, in navigation order. Only list modules that are built.
return [
    \App\Modules\Dashboard\DashboardModule::class,
    \App\Modules\Practice\PracticeModule::class,
    \App\Modules\Lessons\LessonsModule::class,
    \App\Modules\Assessments\AssessmentsModule::class,
    \App\Modules\Tutor\TutorModule::class,
    \App\Modules\Fretboard\FretboardModule::class,
    \App\Modules\Progressions\ProgressionsModule::class,
    \App\Modules\Library\LibraryModule::class,
];
