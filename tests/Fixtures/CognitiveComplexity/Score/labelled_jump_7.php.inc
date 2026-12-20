<?php

function jumps(array $rows) {
    foreach ($rows as $row) { // +1
        foreach ($row as $cell) { // +2 (nesting=1)
            if (! $cell) { // +3 (nesting=2)
                break 2; // +1, a jump out of more than one loop
            }
        }
    }
}
