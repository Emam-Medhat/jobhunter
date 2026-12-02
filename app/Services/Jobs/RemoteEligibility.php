<?php

namespace App\Services\Jobs;

/**
 * Read-only reading of whether a remote job in the Gulf & Egypt scope is really open to people there.
 * The sources (Greenhouse, Lever) do NOT expose an eligibility field, so this is a text reading, never proof.
 * It never changes data. Results:
 *   explicit_allowed  the description EXPLICITLY says who may work the role from a target country ("remote within Egypt", "must be based in the UAE")
 *   country_mentioned a remote location label names a target country ("Remote - UAE") but nothing says candidates there are allowed
 *   contradicted  the text restricts the role to somewhere else ("must reside in the UK", "US only")
 *   mixed         an in-scope office plus remote locations that name only other regions ("Abu Dhabi, UAE; APAC - Remote")
 *   location_only an in-scope place is named, nothing says who may work remotely (ambiguous)
 *   not_in_scope  no in-scope place is named at all
 */
class RemoteEligibility
{
    private const SCOPE = 'egypt|cairo|alexandria|giza|saudi|ksa|riyadh|jeddah|uae|united arab emirates|dubai|abu dhabi|oman|muscat|qatar|doha|kuwait|bahrain|manama';
    private const OTHER = 'uk|united kingdom|england|u\.s\.|usa|us|united states|eu|europe|european union|canada|india|australia|apac|emea|latam|germany|france|spain|singapore';

    /** The text that produced the last classify() result, when there is one. */
    public static ?string $evidence = null;

    public static function classify(?string $location, ?string $description): string
    {
        $loc = mb_strtolower((string) $location);
        $desc = mb_strtolower(strip_tags((string) $description));
        $scope = self::SCOPE; $other = self::OTHER;
        self::$evidence = null; $labelled = false;
        $segments = preg_split('/[;|]/', $loc) ?: [];
        $inScopeLoc = (bool) preg_match("/\\b($scope)\\b/u", $loc);
        $inScopeDesc = (bool) preg_match("/\\b($scope)\\b/u", $desc);
        if (! $inScopeLoc && ! $inScopeDesc) { return 'not_in_scope'; }

        // A restriction to somewhere else beats a mere mention of a Gulf place.
        if (preg_match("/\\b(must|need to|required to|have to)\\s+(be\\s+)?(reside|live|located|based|resident)\\s+(in|within)\\s+(the\\s+)?($other)\\b/u", $desc)
            || preg_match("/\\b($other)[\\s-]+(only|residents only|based only)\\b/u", $desc)
            || preg_match("/\\b(only|exclusively)\\s+(open|available|eligible)\\s+(to|for)\\s+[^.]{0,40}\\b(in|from|residing in|based in)\\s+(the\\s+)?($other)\\b/u", $desc)) {
            return 'contradicted';
        }
        // An explicit tie of the remote work to an in-scope country.
        foreach ($segments as $seg) {
            if (preg_match("/remote/u", $seg) && preg_match("/\\b($scope)\\b/u", $seg)) { $labelled = true; }
        }
        if (preg_match("/\\bremote\\b[^.]{0,40}\\b(within|in|from)\\s+(the\\s+)?($scope)\\b/u", $desc, $m)
            || preg_match("/\\b(must|need to|required to)\\s+(be\\s+)?(reside|live|located|based|resident)\\s+(in|within)\\s+(the\\s+)?($scope)\\b/u", $desc, $m)
            || preg_match("/\\b(open to|hiring|candidates?|applicants?)\\s+(located\\s+|based\\s+|residing\\s+)?(in|from|across)\\s+(the\\s+)?($scope)\\b/u", $desc, $m)) {
            self::$evidence = trim($m[0]);
            return 'explicit_allowed';
        }
        if ($labelled) { self::$evidence = 'Location label: '.trim((string) $location); return 'country_mentioned'; }
        // In-scope office plus remote segments that name only other regions.
        $officeInScope = false; $remoteOther = false;
        foreach ($segments as $seg) {
            if (preg_match("/\\b($scope)\\b/u", $seg) && ! preg_match('/remote/u', $seg)) { $officeInScope = true; }
            if (preg_match('/remote/u', $seg) && ! preg_match("/\\b($scope)\\b/u", $seg)) { $remoteOther = true; }
        }
        if ($officeInScope && $remoteOther) { return 'mixed'; }

        return 'location_only';
    }

    public const VALUES = ['explicit_allowed', 'country_mentioned', 'location_only', 'other_regions', 'unknown'];

    /** Stored value. NULL when the job is not remote. [value, reason]; the matched text is in self::$evidence. */
    public static function value(?string $workplaceType, ?string $location, ?string $description): array
    {
        $isRemote = $workplaceType === 'remote' || (bool) preg_match('/remote/i', (string) $location);
        if (! $isRemote) { return [null, null]; }

        return match (self::classify($location, $description)) {
            'explicit_allowed' => ['explicit_allowed', 'Description says candidates in a Gulf or Egypt country may do the remote work (read from text, not employer-verified)'],
            'country_mentioned' => ['country_mentioned', 'A remote location label names a Gulf or Egypt country; nothing says candidates there are allowed'],
            'contradicted' => ['other_regions', 'Posting restricts the role to another region'],
            'mixed' => ['other_regions', 'Gulf office; remote locations listed are other regions'],
            'location_only' => ['location_only', 'Gulf or Egypt place named, but nothing says who may work remotely'],
            default => ['unknown', 'No Gulf or Egypt place named'],
        };
    }
}
