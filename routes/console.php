<?php

// Each module registers its scheduled tasks / closures in routes/schedule/<module>.php
foreach (glob(__DIR__.'/schedule/*.php') ?: [] as $file) {
    require $file;
}
