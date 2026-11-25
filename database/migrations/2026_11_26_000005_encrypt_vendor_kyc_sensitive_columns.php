<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'vendor_kyc_profiles';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->text('pan_number')->nullable()->change();
            $table->text('bank_account_no')->nullable()->change();
        });

        if (! Schema::hasColumn(self::TABLE, 'pan_number_index')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->char('pan_number_index', 64)->nullable()->index();
            });
        }

        DB::table(self::TABLE)->orderBy('id')->each(function (object $row): void {
            $updates = [];

            if ($row->pan_number !== null && $row->pan_number !== '') {
                $plain = $this->plain($row->pan_number);
                $updates['pan_number'] = Crypt::encryptString($plain);
                $updates['pan_number_index'] = hash_hmac('sha256', strtoupper(trim($plain)), (string) config('app.key'));
            }

            if ($row->bank_account_no !== null && $row->bank_account_no !== '') {
                $updates['bank_account_no'] = Crypt::encryptString($this->plain($row->bank_account_no));
            }

            if ($updates !== []) {
                DB::table(self::TABLE)->where('id', $row->id)->update($updates);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        DB::table(self::TABLE)->orderBy('id')->each(function (object $row): void {
            DB::table(self::TABLE)->where('id', $row->id)->update([
                'pan_number' => $row->pan_number === null ? null : $this->plain($row->pan_number),
                'bank_account_no' => $row->bank_account_no === null ? null : $this->plain($row->bank_account_no),
            ]);
        });

        if (Schema::hasColumn(self::TABLE, 'pan_number_index')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropIndex(['pan_number_index']);
                $table->dropColumn('pan_number_index');
            });
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->string('pan_number', 20)->nullable()->change();
            $table->string('bank_account_no')->nullable()->change();
        });
    }

    private function plain(string $stored): string
    {
        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return $stored;
        }
    }
};
