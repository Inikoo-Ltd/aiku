<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    private const array LANGUAGES = [
        'el' => ['native_name' => 'Ελληνικά', 'flag' => 'gr.png', 'name' => 'Greek', 'old_flag' => null],
        'da' => ['native_name' => 'Dansk', 'flag' => 'dk.png', 'name' => 'Danish', 'old_flag' => null],
        'fi' => ['native_name' => 'Suomi', 'flag' => 'fi.png', 'name' => 'Finnish', 'old_flag' => 'fi.png'],
        'lt' => ['native_name' => 'Lietuvių', 'flag' => 'lt.png', 'name' => 'Lithuanian', 'old_flag' => 'lt.png'],
        'nb' => ['native_name' => 'Norsk bokmål', 'flag' => 'no.png', 'name' => 'Norwegian Bokmål', 'old_flag' => null],
        'et' => ['native_name' => 'Eesti', 'flag' => 'ee.png', 'name' => 'Estonian', 'old_flag' => 'et.png'],
    ];

    private const array FLAGS = [
        'cs' => ['flag' => 'cz.png', 'old_flag' => 'cs.png'],
        'ne' => ['flag' => 'np.png', 'old_flag' => 'ne.png'],
        'sv' => ['flag' => 'se.png', 'old_flag' => 'sv.png'],
    ];

    public function up(): void
    {
        foreach (self::LANGUAGES as $code => $language) {
            DB::table('languages')->where('code', $code)->update([
                'status'      => '1',
                'native_name' => $language['native_name'],
                'flag'        => $language['flag'],
            ]);
        }

        foreach (self::FLAGS as $code => $language) {
            DB::table('languages')->where('code', $code)->update(['flag' => $language['flag']]);
        }

        DB::table('languages')->where('code', 'it')->update(['native_name' => 'Italiano']);
    }

    public function down(): void
    {
        foreach (self::LANGUAGES as $code => $language) {
            DB::table('languages')->where('code', $code)->update([
                'status'      => '0',
                'native_name' => $language['name'],
                'flag'        => $language['old_flag'],
            ]);
        }

        foreach (self::FLAGS as $code => $language) {
            DB::table('languages')->where('code', $code)->update(['flag' => $language['old_flag']]);
        }

        DB::table('languages')->where('code', 'it')->update(['native_name' => 'Italian']);
    }
};
