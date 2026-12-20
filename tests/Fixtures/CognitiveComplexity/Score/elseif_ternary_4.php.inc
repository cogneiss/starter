<?php

function elseifTernary($a) {
    if ($a) { // +1
    } elseif ($a ? 1 : 0) { // +1, ternary +2 (nesting=1)
    }
}
