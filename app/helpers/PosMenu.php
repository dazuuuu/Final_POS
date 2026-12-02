<?php
// app/helpers/PosMenu.php
// The ONE definition of the POS menu. The desktop sidebar, the phone bottom
// bar + "Menu" drawer and the Help Centre all render from groups(), so a page
// added here shows up everywhere. Every link is capability / package gated.
//
// Groups (only those with at least one visible link are returned):
//   home        Dashboard
//   shop        New sale, credit sales, held sales, payments, returns…
//   restaurant  (Restaurant POS package)
//   services    (Services package)
//   stock       Inventory, record stock, products, warehouse, devices…
//   money       Expenses, finances, sales, reports
//   people      Customers, staff, permissions, attendance
//   business    Shops, admins, settings, updates…
//   help        Help centre, support tickets
//
// Owners can arrange their own menu (super/settings/menu.php): the order of
// groups and of links inside each group, links pinned to a "Quick access"
// group under Home, and links hidden. Saved per owner in menu_prefs and
// applied last, so it only reorders what the owner may already see.

class PosMenu
{
    /** @return array<int, array{key:string,label:string,icon:string,links:array<int,array{0:string,1:string,2:string,3?:?string}>}> */
    /** "2 new" when support alerts are waiting for this owner. */
    private static function newAlerts(): ?string
    {
        try {
            $n = class_exists('Alerts') ? Alerts::unreadCount(Features::accountId((int) TenantContext::tenantId()), (int) TenantContext::userId()) : 0;
            return $n ? $n . ' new' : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /** Is the Website API add-on switched on for this account? */
    private static function apiOn(): bool
    {
        try {
            $tid = TenantContext::tenantId();
            return $tid !== null && class_exists('ShopApi') && ShopApi::enabled(Features::accountId((int) $tid));
        } catch (Throwable $e) {
            return false;
        }
    }

    /** Staff whose position is Chef / Kitchen / Cook. */
    private static function isKitchen(): bool
    {
        try {
            $st = Database::pdo()->prepare('SELECT position FROM users WHERE id = ?');
            $st->execute([TenantContext::userId()]);
            return in_array(strtolower(trim((string) $st->fetchColumn())), ['chef', 'kitchen', 'cook'], true);
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function groups(bool $arranged = true): array
    {
        $staff = TenantContext::role() === 'staff';
        $owner = TenantContext::role() === 'tenant_owner';
        $can = fn(string $c) => TenantContext::can($c);
        $shop = Features::enabled(Features::SHOP_POS);
        $common = Features::anyPackage(); // staff, sales, credit/held, reports, printer, inventory: every package
        // Restaurant-only accounts have their own orders, stock and payments — no shop menus.
        $restOnly = !$shop && Features::enabled(Features::RESTAURANT_POS);
        // Services accounts: Operations / Management / Finances menus; the retail shop only joins as an add-on.
        $svcMode = Features::servicesMode();
        $rmMode = Features::recordMgmtOnly();
        $shopCommon = $common && !$restOnly && (!$svcMode || $shop) && !$rmMode;
        $main = $owner && ShopContext::isMainShop();
        $primary = $owner && self::isPrimaryOwner();
        $money = PageGuard::seesMoney();
        $a = $staff ? 'staff' : 'super';
        $pay = $can(Capabilities::PAYMENTS_PROCESS);
        $credit = $can(Capabilities::CREDIT_SALES);
        $invEdit = $can(Capabilities::INVENTORY_EDIT);
        // Basic (20k) accounts still see Pro links, badged; the page gate sends them to the upgrade page.
        $pro = Features::isBasic() ? 'Pro' : null;

        // [label, icon, path, visible, badge?]
        $g = [];
        $g[] = ['home', 'Home', 'fa-house', [
            ['Dashboard', 'fa-gauge-high', $staff ? 'staff/dashboard/' : 'super/dashboard/', true],
            ['Statement', 'fa-file-lines', 'super/statements/', $money],
            ['Opening & closing sales', 'fa-sun', 'super/day/', true],
            ['My WhatsApp', 'fa-comment-dots', "$a/whatsapp/", true], // everyone: the number receipts are sent from
        ]];

        $g[] = ['shop', 'Shop', 'fa-cash-register', !$shopCommon ? [] : [
            ['New sale', 'fa-cash-register', $staff ? 'staff/dashboard/' : 'super/pos/', $shop && $can(Capabilities::SALES_RECORD)],
            ['Credit sale', 'fa-hand-holding-dollar', "$a/orders/", $credit],
            ['Held sales', 'fa-pause', "$a/orders/held.php", $can(Capabilities::SALES_RECORD)],
            ['Credit book', 'fa-book', "$a/credits/", $staff ? ($credit || $pay) : $credit],
            ['Payments', 'fa-money-check-dollar', "$a/payments/", $shop && $pay],
            ['Returns', 'fa-rotate-left', "$a/orders/return.php", $shop && $pay],
            ['Documents', 'fa-file-invoice', 'super/documents/', $shop && !$staff],
            ['Share catalogue', 'fa-store', 'super/catalogue/', $shop && !$staff && $can(Capabilities::CATALOGUE_SEND)],
        ]];

        if (Features::enabled(Features::RESTAURANT_POS)) {
            $g[] = ['restaurant', 'Restaurant', 'fa-utensils', [
                ['Kitchen', 'fa-fire-burner', 'super/restaurant/kitchen.php', $owner || self::isKitchen()],
                ['New order', 'fa-cash-register', 'super/restaurant/pos.php', $staff || $can(Capabilities::SALES_RECORD)],
                [$staff ? 'My orders' : 'Orders', 'fa-receipt', 'super/restaurant/orders.php', $staff || $can(Capabilities::SALES_RECORD)],
                ['Payments', 'fa-money-bill-wave', 'super/restaurant/payments.php', $pay, $pay ? self::onlineOrders() : null],
                ['Sales', 'fa-chart-column', 'super/restaurant/sales.php', $money && $can(Capabilities::REPORTS_VIEW)],
                ['Reports', 'fa-chart-line', 'super/restaurant/reports.php', $money && $can(Capabilities::REPORTS_VIEW)],
                ['Share menu / QR', 'fa-qrcode', 'super/restaurant/share.php', !$staff && $can(Capabilities::SETTINGS_MANAGE)],
                ['Waiters & staff', 'fa-user-tie', 'super/restaurant/staff.php', !$staff && $can(Capabilities::STAFF_MANAGE)],
                ['Menu', 'fa-bowl-food', 'super/restaurant/menu.php', !$staff && $invEdit],
                ['Menu categories', 'fa-tags', 'super/restaurant/categories.php', !$staff && $invEdit],
                ['Ingredients', 'fa-carrot', 'super/restaurant/ingredients.php', !$staff && $invEdit],
                ['Store stock', 'fa-boxes-stacked', 'super/restaurant/stock.php', !$staff && $invEdit],
                ['Transfers', 'fa-right-left', 'super/restaurant/transfer.php', !$staff && $invEdit],
            ]];
        }

        if (Features::enabled(Features::RESTAURANT_ROOMS)) {
            $g[] = ['rooms', 'Rooms & bookings', 'fa-hotel', [
                ['Reception', 'fa-bell-concierge', 'super/restaurant/stays.php', $can(Capabilities::ROOMS_DESK)],
                ['New guest', 'fa-user-plus', 'super/restaurant/stay-new.php', $can(Capabilities::ROOMS_DESK)],
                ['Rooms', 'fa-bed', 'super/restaurant/rooms.php', $can(Capabilities::ROOMS_MANAGE)],
                ['Table bookings', 'fa-users-rectangle', 'super/restaurant/table-bookings.php', $can(Capabilities::TABLE_BOOKINGS)],
                ['Family platters', 'fa-layer-group', 'super/restaurant/platters.php', $can(Capabilities::TABLE_BOOKINGS)],
            ]];
        }

        if ($svcMode) {
            $deskOk = $owner || $can(Capabilities::SERVICES_BOOK) || $can(Capabilities::SERVICES_CASHIER);
            $g[] = ['operations', 'Operations', 'fa-clipboard-list', [
                ['Serving', 'fa-hand-sparkles', 'super/services/serving.php', true],
                ['New client', 'fa-user-plus', 'super/services/new.php', true],
                ['Front desk', 'fa-clipboard-list', 'super/services/', $deskOk],
                ['My clients', 'fa-user-check', 'super/services/mine.php', true],
                ['Record my job', 'fa-pen-to-square', 'super/services/my-job.php', !$owner],
            ]];
            $g[] = ['management', 'Management', 'fa-sitemap', $staff ? [] : [
                ['Staff', 'fa-user-gear', 'super/staff/', $can(Capabilities::STAFF_MANAGE)],
                ['Permissions', 'fa-key', 'super/staff/permissions.php', $can(Capabilities::STAFF_MANAGE)],
                ['Attendance', 'fa-clock', 'super/staff/attendance.php', $can(Capabilities::STAFF_MANAGE)],
                ['Customers', 'fa-address-book', 'super/customers/', $shop && $can(Capabilities::CUSTOMERS_MANAGE)],
                ['Inventory', 'fa-warehouse', 'super/inventory/', $can(Capabilities::INVENTORY_VIEW) || $invEdit],
                ['Record stock', 'fa-truck-ramp-box', 'super/stock/new.php', $invEdit],
                ['Import products', 'fa-file-import', 'super/import/store.php', $owner && $invEdit],
                ['Import photos', 'fa-images', 'super/import/photos.php', $owner && $invEdit],
                ['Admins', 'fa-user-shield', 'super/admins/', $primary, $pro],
                [ShopContext::isMainShop() ? 'My shops' : 'Shops', 'fa-shop', 'super/shops/', $shop && $owner, $pro],
            ]];
            $g[] = ['finances', 'Finances', 'fa-wallet', [
                ['Services & prices', 'fa-list', 'super/services/catalog.php', $can(Capabilities::SERVICES_MANAGE)],
                ['Commissions', 'fa-percent', 'super/services/commissions.php', $money],
                ['Pay staff', 'fa-hand-holding-dollar', 'super/services/payouts.php', $can(Capabilities::SERVICES_PAYOUT)],
                ['Expenses', 'fa-file-invoice-dollar', "$a/expenses/", $can(Capabilities::EXPENSES_RECORD)],
                ['Finances', 'fa-scale-balanced', 'super/finances/', $money],
                [$staff ? 'My sales' : 'Sales', 'fa-receipt', "$a/sales/", $staff ? $can(Capabilities::SALES_VIEW) : $money],
                ['Reports', 'fa-chart-line', 'super/reports/', $money && $can(Capabilities::REPORTS_VIEW)],
            ]];
        } elseif (Features::enabled(Features::SERVICES)) {
            $g[] = ['services', 'Services', 'fa-user-gear', [
                ['Front desk', 'fa-clipboard-list', 'super/services/', $owner || $can(Capabilities::SERVICES_BOOK) || $can(Capabilities::SERVICES_CASHIER)],
                ['New client', 'fa-user-plus', 'super/services/new.php', $can(Capabilities::SERVICES_BOOK)],
                ['My clients', 'fa-user-check', 'super/services/mine.php', true],
                ['Services & prices', 'fa-list', 'super/services/catalog.php', $can(Capabilities::SERVICES_MANAGE)],
                ['Commissions', 'fa-percent', 'super/services/commissions.php', $money],
                ['Pay staff', 'fa-hand-holding-dollar', 'super/services/payouts.php', $can(Capabilities::SERVICES_PAYOUT)],
                ['Record my job', 'fa-pen-to-square', 'super/services/my-job.php', !$owner],
            ]];
        }

        if ($rmMode) {
            $g[] = ['recordmgmt', 'Record Management', 'fa-user-clock', [
                ['Operations', 'fa-clipboard-list', 'super/recordmgmt/', $canOperate = $owner || $can(Capabilities::RM_OPERATIONS)],
                ['Services', 'fa-list', 'super/recordmgmt/services.php', $owner || $can(Capabilities::RM_MANAGE)],
                ['Products', 'fa-box', 'super/recordmgmt/products.php', $owner || $can(Capabilities::RM_MANAGE)],
            ]];
            $g[] = ['rmfinance', 'Finances', 'fa-sack-dollar', [
                ['Commissions', 'fa-percent', 'super/recordmgmt/commissions.php', $money || $canOperate],
                ['Finance View', 'fa-chart-pie', 'super/recordmgmt/finance-view.php', $money],
                ['Operations report', 'fa-table-list', 'super/recordmgmt/operations-report.php', $money || $canOperate],
                ['Pay employees', 'fa-hand-holding-dollar', 'super/recordmgmt/payments.php', $owner || $can(Capabilities::RM_PAYOUT)],
                ['Expenses', 'fa-file-invoice-dollar', 'super/recordmgmt/expenses.php', $owner || $can(Capabilities::RM_EXPENSES)],
                ['Expenses report', 'fa-file-invoice', 'super/recordmgmt/expenses-report.php', $money],
                ['Wallet', 'fa-wallet', 'super/recordmgmt/wallet.php', $owner || $can(Capabilities::RM_WALLET)],
                ['Employee tracker', 'fa-chart-line', 'super/recordmgmt/tracker.php', $money],
            ]];
        }

        $elec = Features::enabled(Features::ELECTRONICS);
        $g[] = ['stock', 'Stock', 'fa-boxes-stacked', $restOnly || ($svcMode && !$shop) || $rmMode ? [] : [
            ['Inventory', 'fa-warehouse', "$a/inventory/", $common && ($can(Capabilities::INVENTORY_VIEW) || $invEdit)],
            ['Record stock', 'fa-truck-ramp-box', "$a/stock/new.php", $common && ($staff ? $can(Capabilities::STOCK_ENTER) : $invEdit)],
            ['Products', 'fa-box', 'super/products/', $shop && !$staff && $invEdit],
            ['Categories', 'fa-tags', 'super/categories/', $shop && !$staff && $invEdit],
            ['Suppliers', 'fa-truck-field', "$a/suppliers/", $shop && $invEdit],
            ['Import products', 'fa-file-import', 'super/import/store.php', $common && $owner && $invEdit],
            ['Import photos', 'fa-images', 'super/import/photos.php', $common && $owner && $invEdit],
            ...self::fieldLinks($shop && !$staff && $invEdit),
            ['Purchases', 'fa-cart-flatbed', 'super/purchases/', $shop && $money, $pro],
            ['Warehouse', 'fa-building', 'super/warehouse/', $shop && $main, $pro],
            ['Transfer stock', 'fa-right-left', 'super/transfer/', $shop && $owner && $invEdit, $pro], // any shop → any of the owner's other shops
            ['Devices & serials', 'fa-mobile-screen', 'super/electronics/', $elec && $can(Capabilities::INVENTORY_VIEW)],
            ['Warranty & repairs', 'fa-screwdriver-wrench', 'super/electronics/repairs.php', $elec && $can(Capabilities::SALES_RECORD)],
        ]];

        $g[] = ['money', 'Money', 'fa-wallet', !$shopCommon || $svcMode || $rmMode ? [] : [
            ['Expenses', 'fa-file-invoice-dollar', "$a/expenses/", $shop && $can(Capabilities::EXPENSES_RECORD)],
            ['Finances', 'fa-scale-balanced', 'super/finances/', $shop && $money],
            [$staff ? 'My sales' : 'Sales', 'fa-receipt', "$a/sales/", $staff ? $can(Capabilities::SALES_VIEW) : $money],
            ['Receipts', 'fa-file-invoice', 'super/receipts/', $shop && $can(Capabilities::SALES_VIEW)],
            ['Profits', 'fa-chart-pie', 'super/profits/', $shop && $money],
            ['Reports', 'fa-chart-line', 'super/reports/', $money && $can(Capabilities::REPORTS_VIEW)],
        ]];

        $g[] = ['people', $rmMode ? 'My people' : 'People', 'fa-users', $rmMode ? [
            ['Employees', 'fa-users-gear', 'super/recordmgmt/employees.php', $owner || $can(Capabilities::RM_MANAGE)],
            ['Staff (logins)', 'fa-user-gear', 'super/staff/', $can(Capabilities::STAFF_MANAGE)],
            ['Admins', 'fa-user-shield', 'super/admins/', $primary], // an admin created here can't create further admins
            ['Permissions', 'fa-key', 'super/staff/permissions.php', $can(Capabilities::STAFF_MANAGE)],
            ['Employees report', 'fa-file-lines', 'super/recordmgmt/employees-report.php', $money || $can(Capabilities::RM_MANAGE)],
            ['Staff report', 'fa-file-lines', 'super/recordmgmt/staff-report.php', $owner],
        ] : (!$common || $staff || $svcMode ? [] : [
            ['Customers', 'fa-address-book', 'super/customers/', $shop && $can(Capabilities::CUSTOMERS_MANAGE)],
            ['Staff', 'fa-user-gear', 'super/staff/', $can(Capabilities::STAFF_MANAGE)],
            ['Permissions', 'fa-key', 'super/staff/permissions.php', $can(Capabilities::STAFF_MANAGE)],
            ['Attendance', 'fa-clock', 'super/staff/attendance.php', $can(Capabilities::STAFF_MANAGE)],
        ])];

        $updates = $shop && $main ? count(Updates::pending()) : 0;
        $g[] = ['business', $staff ? 'Account' : 'Business', 'fa-briefcase', ($svcMode || $rmMode) && !$staff ? [] : [
            [ShopContext::isMainShop() ? 'My shops' : 'Shops', 'fa-shop', 'super/shops/', $shop && $owner, $pro],
            ['Admins', 'fa-user-shield', 'super/admins/', $primary, $pro],
            ['Updates', 'fa-download', 'super/updates/', $shop && $main, $updates ? $updates . ' new' : null],
            ['Cleanup', 'fa-broom', 'super/cleanup/', $shop && $primary],
            ['Website API', 'fa-plug', 'super/api/', $owner, $owner && !self::apiOn() ? 'Premium' : null],
            ['Printer setup', 'fa-print', 'staff/printer/', $staff && $common],
            ['Change PIN', 'fa-key', 'staff/change-pin.php', $staff],
            ['Backup', 'fa-shield-halved', 'staff/account-backup-list.php', $staff],
        ]];

        // Settings: every package, owner side.
        $g[] = ['settings', 'Settings', 'fa-gear', $staff ? [] : [
            ['Shop details', 'fa-store', 'super/settings/', $common && $can(Capabilities::SETTINGS_MANAGE)],
            ['Change password', 'fa-key', 'super/settings/password.php', !$staff],
            ['Printer setup', 'fa-print', 'super/printer/', $common],
            ['Navigation menu', 'fa-arrow-down-up-across-line', 'super/settings/menu.php', $owner],
            ['Export & import', 'fa-right-left', 'super/backup/', $common && $primary],
            ['Add-ons', 'fa-puzzle-piece', 'super/settings/addons.php', $svcMode && $primary, $svcMode && !$shop ? 'Shop' : null],
            ['Website API', 'fa-plug', 'super/api/', $svcMode && $owner, $svcMode && $owner && !self::apiOn() ? 'Premium' : null],
            ['Clean records', 'fa-broom', 'super/recordmgmt/cleanup.php', $rmMode && $owner],
            ['Business hours', 'fa-clock', 'super/recordmgmt/hours.php', $rmMode && $owner],
            ['Backup', 'fa-shield-halved', 'super/backup-files.php', $common],
        ]];

        $replies = self::ticketReplies();
        $g[] = ['help', 'Help', 'fa-life-ring', [
            ['Help centre', 'fa-circle-question', "$a/guide/", true],
            ['News & alerts', 'fa-bullhorn', 'super/alerts/', $owner, $owner ? self::newAlerts() : null],
            ['Support tickets', 'fa-ticket', 'super/help/tickets.php', true, $replies ? $replies . ' new' : null],
        ]];

        if ($svcMode) { // Home, Operations, Management, Finances, then the shop (if added), Settings, Help
            $rank = array_flip(['home', 'operations', 'management', 'finances', 'shop', 'stock', 'business', 'settings', 'help']);
            usort($g, fn($x, $y) => ($rank[$x[0]] ?? 50) <=> ($rank[$y[0]] ?? 50));
        } elseif ($rmMode) { // Home, Record Management, Finances, My people, Settings, Help
            $rank = array_flip(['home', 'recordmgmt', 'rmfinance', 'people', 'settings', 'help']);
            usort($g, fn($x, $y) => ($rank[$x[0]] ?? 50) <=> ($rank[$y[0]] ?? 50));
        }
        $out = [];
        foreach ($g as [$key, $label, $icon, $links]) {
            $links = array_values(array_map(
                fn($l) => [$l[0], $l[1], $l[2], $l[4] ?? null],
                array_filter($links, fn($l) => $l[3])
            ));
            if ($links) {
                $out[] = ['key' => $key, 'label' => $label, 'icon' => $icon, 'links' => $links];
            }
        }
        return $arranged && $owner ? self::arrange($out, self::prefs()) : $out;
    }

    /** This owner's saved arrangement: [groups => keys[], links => [group => paths[]], pinned => paths[], hidden => paths[]]. */
    public static function prefs(): array
    {
        $empty = ['groups' => [], 'links' => [], 'pinned' => [], 'hidden' => []];
        try {
            self::ensurePrefsTable();
            $st = Database::pdo()->prepare('SELECT prefs FROM menu_prefs WHERE user_id = ?');
            $st->execute([(int) TenantContext::userId()]);
            $p = json_decode((string) $st->fetchColumn(), true);
            return is_array($p) ? array_merge($empty, array_intersect_key($p, $empty)) : $empty;
        } catch (\Throwable $e) {
            return $empty;
        }
    }

    public static function savePrefs(array $prefs): void
    {
        self::ensurePrefsTable();
        $clean = [
            'groups' => array_values(array_filter((array) ($prefs['groups'] ?? []), 'is_string')),
            'links'  => array_map(fn($l) => array_values(array_filter((array) $l, 'is_string')), array_filter((array) ($prefs['links'] ?? []), 'is_array')),
            'pinned' => array_values(array_filter((array) ($prefs['pinned'] ?? []), 'is_string')),
            'hidden' => array_values(array_filter((array) ($prefs['hidden'] ?? []), 'is_string')),
        ];
        Database::pdo()->prepare('INSERT INTO menu_prefs (user_id, prefs) VALUES (?, ?) ON DUPLICATE KEY UPDATE prefs = VALUES(prefs)')
            ->execute([(int) TenantContext::userId(), json_encode($clean)]);
    }

    public static function resetPrefs(): void
    {
        self::ensurePrefsTable();
        Database::pdo()->prepare('DELETE FROM menu_prefs WHERE user_id = ?')->execute([(int) TenantContext::userId()]);
    }

    /** Apply an arrangement to groups(false). Home stays first; the Dashboard and "Arrange menu" can't be hidden. */
    public static function arrange(array $groups, array $prefs): array
    {
        $keep = ['super/dashboard/', 'super/settings/menu.php'];
        $hidden = array_diff($prefs['hidden'], $keep);
        $pinned = [];
        foreach ($groups as &$g) {
            $order = array_flip($prefs['links'][$g['key']] ?? []);
            $links = [];
            foreach ($g['links'] as $i => $l) {
                if (in_array($l[2], $hidden, true)) { continue; }
                if ($g['key'] !== 'home' && in_array($l[2], $prefs['pinned'], true)) { $pinned[$l[2]] = $l; continue; }
                $links[] = [$order[$l[2]] ?? 1000 + $i, $l];
            }
            usort($links, fn($a, $b) => $a[0] <=> $b[0]);
            $g['links'] = array_column($links, 1);
        }
        unset($g);
        $groups = array_values(array_filter($groups, fn($g) => $g['links']));

        $gOrder = array_flip($prefs['groups']);
        $home = array_values(array_filter($groups, fn($g) => $g['key'] === 'home'));
        $rest = array_values(array_filter($groups, fn($g) => $g['key'] !== 'home'));
        $idx = array_flip(array_column($rest, 'key'));
        usort($rest, fn($a, $b) => ($gOrder[$a['key']] ?? 1000 + $idx[$a['key']]) <=> ($gOrder[$b['key']] ?? 1000 + $idx[$b['key']]));

        if ($pinned) {
            $pOrder = array_flip($prefs['pinned']);
            uksort($pinned, fn($a, $b) => $pOrder[$a] <=> $pOrder[$b]);
            array_unshift($rest, ['key' => 'pinned', 'label' => 'Quick access', 'icon' => 'fa-star', 'links' => array_values($pinned)]);
        }
        return array_merge($home, $rest);
    }

    private static function ensurePrefsTable(): void
    {
        static $done = false;
        if ($done) { return; }
        Database::pdo()->exec(
            'CREATE TABLE IF NOT EXISTS menu_prefs (
                user_id INT NOT NULL PRIMARY KEY,
                prefs TEXT NOT NULL,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $done = true;
    }

    /**
     * Path of the link matching the current page — the longest match wins, so
     * /orders/held.php highlights "Held sales", not "Credit sale".
     */
    public static function activePath(array $groups): ?string
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
        $best = null;
        $bestLen = 0;
        foreach ($groups as $grp) {
            foreach ($grp['links'] as $l) {
                $p = '/' . rtrim(preg_replace('/index\.php$/', '', $l[2]), '/');
                if (strpos($uri, $p) !== false && strlen($p) > $bestLen) {
                    $best = $l[2];
                    $bestLen = strlen($p);
                }
            }
        }
        return $best;
    }

    /** Key of the group holding the active link. */
    public static function activeGroup(array $groups, ?string $active): ?string
    {
        foreach ($groups as $grp) {
            foreach ($grp['links'] as $l) {
                if ($l[2] === $active) {
                    return $grp['key'];
                }
            }
        }
        return null;
    }

    /** One link per extra product field the account uses (ProductFields), plus the chooser. */
    private static function fieldLinks(bool $show): array
    {
        $out = [];
        foreach (ProductFields::enabled() as $k) {
            [, $plural, $icon] = ProductFields::FIELDS[$k];
            $out[] = [$plural, $icon, $k === 'subcategory' ? 'super/subcategories/' : "super/fields/?type=$k", $show];
        }
        $out[] = ['Product fields', 'fa-sliders', 'super/fields/', $show && TenantContext::role() === 'tenant_owner'];
        return $out;
    }

    private static function isPrimaryOwner(): bool
    {
        if (isset($_SESSION['is_primary'])) {
            return (bool) $_SESSION['is_primary'];
        }
        $stmt = Database::pdo()->prepare('SELECT owner_user_id FROM tenants WHERE id = ? LIMIT 1');
        $stmt->execute([TenantContext::tenantId()]);
        return (int) $stmt->fetchColumn() === (int) TenantContext::userId();
    }

    private static function onlineOrders(): ?string
    {
        try {
            $st = Database::pdo()->prepare("SELECT COUNT(*) FROM rest_orders WHERE tenant_id = ? AND source = 'online' AND status = 'open'");
            $st->execute([TenantContext::tenantId()]);
            $n = (int) $st->fetchColumn();
            return $n ? $n . ' online' : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Tickets support has answered that this account hasn't seen yet. */
    private static function ticketReplies(): int
    {
        try {
            $st = Database::pdo()->prepare('SELECT COUNT(*) FROM support_tickets WHERE account_id = ? AND unread_by_user = 1');
            $st->execute([Features::accountId((int) TenantContext::tenantId())]);
            return (int) $st->fetchColumn();
        } catch (\Throwable $e) {
            return 0;
        }
    }
}
