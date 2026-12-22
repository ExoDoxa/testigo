<?php

namespace App\Explain;

use App\Models\Notice;

interface Explainer
{
    public function explain(Notice $notice, string $locale): Explanation;
}
