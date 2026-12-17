<?php
namespace Olama\Login;
defined('ABSPATH') || exit;

final class Networks {
    public static function clean($input,$school) {
        if (!is_array($input)) wp_die('Invalid policies');
        $out = [];
        foreach ($input as $role=>$rule) {
            if (!is_string($role) || sanitize_key($role)!==$role || !is_array($rule)) wp_die('Invalid role');
            $mode = $rule['mode'] ?? 'any';
            if ($mode==='any' || $role==='administrator') continue;
            if (!in_array($mode,['school','exam','custom','disabled'],true)) wp_die('Invalid network policy');
            if (in_array($mode,['school','exam'],true) && !$school) wp_die('Add school addresses first.');
            $ranges = $rule['ranges'] ?? '';
            if (!is_string($ranges)) wp_die('Invalid ranges');
            try { $ranges = implode(',',self::parse($ranges)); }
            catch (\InvalidArgumentException $e) { wp_die(esc_html($e->getMessage())); }
            if ($mode==='custom' && !$ranges) wp_die('Add permitted addresses first.');
            $out[$role] = compact('mode','ranges');
        }
        return $out;
    }
    public static function allowed($user, $ip=null, $exam=null): bool {
        if (!$user) return false;
        $rules = config('policies');
        if (!$rules || in_array('administrator',$user->roles,true) ||
            (is_multisite() && is_super_admin($user->ID))) return true;
        $ip ??= Access::ip();
        foreach ($user->roles as $role) {
            $rule = $rules[$role] ?? [];
            $mode = $rule['mode'] ?? 'any';
            if ($mode==='any' || ($mode==='exam' && !($exam ?? Access::exam()))) continue;
            if ($mode==='disabled' || !self::contains($ip, $mode==='custom' ? $rule['ranges'] : config('school_ips'))) return false;
        }
        return true;
    }
    public static function parse(string $input): array {
        $out = [];
        foreach (preg_split('/[\s,]+/', trim($input), -1, PREG_SPLIT_NO_EMPTY) as $range) {
            [$address,$bits] = array_pad(explode('/', $range, 2), 2, null);
            if (!filter_var($address, FILTER_VALIDATE_IP)) throw new \InvalidArgumentException('Invalid network address');
            $packed = inet_pton($address);
            $max = strlen($packed)*8;
            if ($bits !== null && (!preg_match('/^[1-9][0-9]{0,2}$/D', $bits) || (int)$bits > $max)) {
                throw new \InvalidArgumentException('Invalid prefix length');
            }
            if ($bits !== null && self::mask($packed,(int)$bits) !== $packed) {
                throw new \InvalidArgumentException('Enter the network base address');
            }
            $out[] = inet_ntop($packed) . ($bits === null ? '' : '/' . $bits);
        }
        return array_values(array_unique($out));
    }
    private static function mask($packed,$bits) {
        $bytes = intdiv($bits,8);
        $prefix = substr($packed,0,$bytes);
        if ($bits%8) $prefix .= chr(ord($packed[$bytes]) & (255 << (8-$bits%8)));
        return str_pad($prefix,strlen($packed),"\0");
    }
    public static function contains($ip,$ranges): bool {
        if (!is_string($ip) || !filter_var($ip,FILTER_VALIDATE_IP)) return false;
        $packed = inet_pton($ip);
        try { $ranges = self::parse($ranges); }
        catch (\InvalidArgumentException $e) { return false; }
        foreach ($ranges as $range) {
            [$base,$bits] = array_pad(explode('/',$range),2,null);
            $network = inet_pton($base);
            if (strlen($packed) === strlen($network) &&
                ($bits === null ? $packed : self::mask($packed,(int)$bits)) === $network) return true;
        }
        return false;
    }
}
