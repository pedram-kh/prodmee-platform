<?php

namespace App\Domain\Sicala\Services;

/**
 * A read tool whose result is a page of the app to open (P2-06, DC-9 = A, QC12 = A): the stream's
 * `tool.status` carries it as `link` ({route, params, label}) and the panel shows a button. The
 * route is one of a fixed list and the parameters ids the person can see; never a URL from data.
 */
interface OpensPage
{
    /**
     * @param  array<string, mixed>  $result  the tool's result
     * @return array{route: string, params: array<string, string>, label: string}|null
     */
    public function link(array $result): ?array;
}
