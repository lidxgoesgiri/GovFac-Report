<?php

namespace App\Modules\Report\Contracts;

interface TagCatalog
{
    /**
     * Daftar seluruh nama tagar yang tersedia di tabel tags.
     *
     * @return list<string>
     */
    public function allNames(): array;
}
