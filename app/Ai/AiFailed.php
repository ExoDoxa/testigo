<?php

namespace App\Ai;

use RuntimeException;

/** The provider answered, but not with something we can use: refused, cut short or malformed. */
class AiFailed extends RuntimeException {}
