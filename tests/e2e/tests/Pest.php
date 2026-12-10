<?php

/*
|--------------------------------------------------------------------------
| Browser configuration
|--------------------------------------------------------------------------
|
| Run headed or with a debugger from the CLI instead of changing this file:
|   composer test -- --headed
|   composer test -- --debug
|
| Helpers live in tests/Helpers/ and are loaded by Pest automatically.
|
*/

pest()->browser()->timeout(10000);
