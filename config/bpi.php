<?php

return [
    /*
    |--------------------------------------------------------------------------
    | COA Missing-MOV Governance Mode
    |--------------------------------------------------------------------------
    | Controls behavior when an indicator reports actual > 0 with 0 MOV files:
    |   - 'warn'   : Soft gate (default) — highlights rows, shows banner, asks
    |                encoder confirmation on submit, and records audit warning.
    |   - 'strict' : Hard gate — blocks submission until every indicator with
    |                actual > 0 has at least 1 MOV file attached.
    |   - 'off'    : Disables MOV completeness warnings/checks.
    */
    'mov_gate_mode' => env('BPI_MOV_GATE_MODE', 'warn'),
];
