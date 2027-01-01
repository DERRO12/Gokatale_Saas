<?php
/**
 * Gokatale: the roles every restaurant starts with. Plain PHP, used by signup (Laravel) and by the
 * legacy migration that gives existing restaurants the same roles. Owners can edit or copy them.
 *
 * Each role maps an access module (tbl_access parent id) to true (every right in it) or a list of
 * the rights it gets. Platform modules (SaaS, plans, licence, plugins, data reset) are never given.
 */
if (!function_exists('gk_role_templates')) {
    function gk_role_templates(): array
    {
        $self = [298 => true, 300 => true, 302 => true, 330 => true, 310 => true]; // own profile, password, PIN, clock in/out
        $reports = array_fill_keys([159, 161, 163, 165, 167, 169, 171, 173, 175, 177, 179, 181, 183, 185, 187, 189, 191, 193, 195, 197, 199, 201, 203, 205, 307, 314, 332, 337, 362, 370], true);

        return [
            'Admin' => ['all' => true, 'except' => [3, 6, 9, 12, 15, 22, 26, 60, 62, 316, 350]] + $self,
            'Manager' => $self + $reports + [
                1 => true, 73 => true, 104 => true,
                67 => ['view', 'enter'], 98 => ['view', 'enter'], 353 => ['view'],
                123 => ['view', 'refund', 'view_invoice', 'change_delivery_address', 'exportDailySales'],
                106 => true, 112 => true, 118 => true, 129 => true, 131 => true, 137 => true, 142 => true,
                147 => true, 151 => true, 155 => true, 207 => true, 212 => true, 217 => true, 223 => true,
                229 => true, 234 => true, 244 => true, 249 => true, 255 => true, 280 => true, 325 => true,
                910 => true, 920 => true,
                340 => true, 346 => true, 291 => ['view'], 900 => true,
            ],
            'Cashier' => $self + [
                73 => true,
                123 => ['view', 'view_invoice'],
                249 => ['add', 'update', 'view'],
                151 => ['add', 'view'],
                159 => true, 314 => true, 900 => ['add', 'update', 'view'],
            ],
            'Accountant' => $self + $reports + [
                1 => true,
                123 => ['view', 'view_invoice', 'exportDailySales'],
                106 => ['view', 'view_details'], 910 => ['view'], 920 => ['view', 'add', 'update', 'payment'],
                142 => true, 255 => true, 147 => true, 151 => true,
                244 => ['view'], 249 => ['view'], 129 => true, 260 => ['view'], 900 => ['view'],
            ],
            // Takes orders at the tables and prints the bill; the cashier takes the money.
            'Waiter' => $self + [
                73 => ['pos_1', 'pos_3', 'pos_8', 'pos_10', 'pos_12', 'pos_17', 'pos_18', 'pos_20'],
                104 => true,
            ],
            // Opens the kitchen and bar screens only.
            'Kitchen' => $self + [98 => ['view', 'enter']],
        ];
    }

    /** Roles for places with tables and a kitchen; a shop does not get them. */
    function gk_role_restaurant_only(): array
    {
        return ['Waiter', 'Kitchen'];
    }

    /**
     * Turn the templates into [role name => list of [parent id, child id]] using the rows of tbl_access
     * (objects or arrays with id, parent_id, function_name).
     */
    function gk_role_template_rows(iterable $access): array
    {
        $byParent = [];
        foreach ($access as $a) {
            $a = (array) $a;
            if ((int) $a['parent_id'] > 0) $byParent[(int) $a['parent_id']][(string) $a['function_name']] = (int) $a['id'];
        }
        $out = [];
        foreach (gk_role_templates() as $role => $spec) {
            $rows = [];
            $all = !empty($spec['all']);
            $except = $spec['except'] ?? [];
            unset($spec['all'], $spec['except']);
            foreach ($byParent as $parent => $kids) {
                if (in_array($parent, $except, true)) continue;
                $want = $all ? true : ($spec[$parent] ?? null);
                if ($want === null) continue;
                foreach ($kids as $fn => $childId) {
                    if ($want === true || in_array($fn, $want, true)) $rows[] = [$parent, $childId];
                }
            }
            $out[$role] = $rows;
        }
        return $out;
    }
}
