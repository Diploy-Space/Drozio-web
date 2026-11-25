<?php

namespace Tests\Feature\Vendor\Kyc;

use App\Models\VendorKycDocument;
use App\Models\VendorKycProfile;
use Tests\TestCase;

class KycSensitiveDataTest extends TestCase
{
    public function test_pan_is_masked_to_first_and_last_two_characters(): void
    {
        $profile = new VendorKycProfile(['pan_number' => 'ABCDE1234F']);

        $this->assertSame('AB******4F', $profile->maskedPanNumber());
    }

    public function test_bank_account_shows_only_the_last_four_digits(): void
    {
        $profile = new VendorKycProfile(['bank_account_no' => '123456789012']);

        $this->assertSame('********9012', $profile->maskedBankAccountNo());
    }

    public function test_missing_values_stay_null_when_masked(): void
    {
        $profile = new VendorKycProfile();

        $this->assertNull($profile->maskedPanNumber());
        $this->assertNull($profile->maskedBankAccountNo());
    }

    public function test_sensitive_columns_are_stored_encrypted(): void
    {
        $profile = new VendorKycProfile(['pan_number' => 'ABCDE1234F', 'bank_account_no' => '123456789012']);

        $this->assertNotSame('ABCDE1234F', $profile->getAttributes()['pan_number']);
        $this->assertNotSame('123456789012', $profile->getAttributes()['bank_account_no']);
        $this->assertSame('ABCDE1234F', $profile->pan_number);
    }

    public function test_pan_search_index_ignores_case_and_whitespace_and_is_not_the_plain_value(): void
    {
        $this->assertSame(VendorKycProfile::panIndex('abcde1234f'), VendorKycProfile::panIndex(' ABCDE1234F '));
        $this->assertNotSame('ABCDE1234F', VendorKycProfile::panIndex('ABCDE1234F'));
    }

    public function test_only_the_private_disk_counts_as_private(): void
    {
        $this->assertTrue((new VendorKycDocument(['storage' => 'local']))->isPrivate());
        $this->assertFalse((new VendorKycDocument(['storage' => 'public']))->isPrivate());
    }
}
