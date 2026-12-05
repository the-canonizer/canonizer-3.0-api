<?php

namespace App\Repository\Search;

use App\Models\Search;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SearchSyncRepository
{
    /** Refresh the search table from MySQL with the stored procedure, then return its rows. */
    public function syncAndFetch(): Collection
    {
        DB::select('CALL sp_sync_data_to_elasticsearch');
        return Search::get();
    }
}
