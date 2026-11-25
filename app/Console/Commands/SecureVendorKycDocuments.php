<?php

namespace App\Console\Commands;

use App\Services\New\VendorKycService;
use Illuminate\Console\Command;

class SecureVendorKycDocuments extends Command
{
    protected $signature = 'kyc:secure-documents';

    protected $description = 'Move vendor KYC documents from public storage to private storage';

    public function handle(VendorKycService $vendorKycService): int
    {
        $moved = $vendorKycService->movePublicDocumentsToPrivate();

        $this->info("Moved {$moved} document(s) to private storage.");

        return self::SUCCESS;
    }
}
