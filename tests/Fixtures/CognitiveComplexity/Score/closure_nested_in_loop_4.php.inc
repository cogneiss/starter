<?php

function mapAll(array $groups) {
    foreach ($groups as $group) { // +1
        array_map(function ($item) { // +0, nesting is now 2
            if ($item) { // +3 (nesting=2)
                return 1;
            }
        }, $group);
    }
}
