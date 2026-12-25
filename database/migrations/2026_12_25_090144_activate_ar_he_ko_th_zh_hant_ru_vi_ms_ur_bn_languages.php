<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    private const array LANGUAGES = [
        'ar'      => ['native_name' => 'العربية', 'flag' => 'ae.png', 'name' => 'Arabic', 'old_flag' => 'ar.png'],
        'he'      => ['native_name' => 'עברית', 'flag' => 'il.png', 'name' => 'Hebrew', 'old_flag' => 'il.png'],
        'ko'      => ['native_name' => '한국어', 'flag' => 'kr.png', 'name' => 'Korean', 'old_flag' => null],
        'th'      => ['native_name' => 'ไทย', 'flag' => 'th.png', 'name' => 'Thai', 'old_flag' => 'th.png'],
        'zh-Hant' => ['native_name' => '繁體中文', 'flag' => 'tw.png', 'name' => 'Chinese (traditional)', 'old_flag' => null],
        'ru'      => ['native_name' => 'Русский', 'flag' => 'ru.png', 'name' => 'Russian', 'old_flag' => 'ru.png'],
        'vi'      => ['native_name' => 'Tiếng Việt', 'flag' => 'vn.png', 'name' => 'Vietnamese', 'old_flag' => 'vi.png'],
        'ms'      => ['native_name' => 'Bahasa Melayu', 'flag' => 'my.png', 'name' => 'Malay', 'old_flag' => 'ms.png'],
        'ur'      => ['native_name' => 'اردو', 'flag' => 'pk.png', 'name' => 'Urdu', 'old_flag' => null],
        'bn'      => ['native_name' => 'বাংলা', 'flag' => 'bd.png', 'name' => 'Bengali', 'old_flag' => 'bn.png'],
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
    }
};
