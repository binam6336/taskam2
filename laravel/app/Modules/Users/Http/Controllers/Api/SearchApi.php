<?php
declare(strict_types=1);

namespace KarlixLaravel\Modules\Users\Http\Controllers\Api;

use KarlixLaravel\Shared\Http\Controllers\ApiController;
use KarlixLaravel\Shared\Domain\GlobalSearch;

/** جستجوی سراسری (v7.13) — همان نتایج نوار جستجوی بالای پنل */
final class SearchApi extends ApiController
{
    public function search()
    {
        $this->ok(GlobalSearch::run($this->uid, $this->request->str('q', GlobalSearch::MAX_LEN)));
    }
}
