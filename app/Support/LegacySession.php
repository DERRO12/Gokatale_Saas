<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Reads the back office's CodeIgniter session (database driver, table tbl_sessions, cookie "sess"),
 * so pages ported to Laravel share the restaurant user's login with the pages still in legacy/.
 * Laravel only reads it; logging in and out stays with the legacy app until that is ported.
 */
class LegacySession
{
    public const COOKIE = 'sess';

    public const LIFETIME = 7200;   // legacy/application/config/config.php sess_expiration

    /** @return array<string, mixed>|null */
    public static function read(Request $request): ?array
    {
        $id = (string) $request->cookies->get(self::COOKIE, '');
        if (! preg_match('/^[a-z0-9,-]{20,128}$/i', $id)) {
            return null;
        }
        $row = DB::table('tbl_sessions')->where('id', $id)->where('timestamp', '>', time() - self::LIFETIME)->first(['data']);

        return $row ? self::decode((string) $row->data) : null;
    }

    /**
     * Decodes PHP's native "php" session format: key|serialized-value, repeated.
     *
     * @return array<string, mixed>
     */
    public static function decode(string $data): array
    {
        $out = [];
        $pos = 0;
        $len = strlen($data);
        while ($pos < $len) {
            $bar = strpos($data, '|', $pos);
            if ($bar === false) {
                break;
            }
            $key = substr($data, $pos, $bar - $pos);
            $value = @unserialize(substr($data, $bar + 1), ['allowed_classes' => false]);
            if ($value === false && substr($data, $bar + 1, 4) !== 'b:0;') {
                break;   // unreadable: stop rather than guess
            }
            $out[$key] = $value;
            $pos = $bar + 1 + strlen(serialize($value));
        }

        return $out;
    }
}
