package tech.gokatale.pos;

import android.Manifest;
import android.annotation.SuppressLint;
import android.app.Activity;
import android.app.AlertDialog;
import android.bluetooth.BluetoothAdapter;
import android.bluetooth.BluetoothDevice;
import android.bluetooth.BluetoothManager;
import android.bluetooth.BluetoothSocket;
import android.content.Context;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.os.Build;
import android.os.Handler;
import android.os.Looper;
import android.print.PrintAttributes;
import android.print.PrintManager;
import android.text.Html;
import android.text.InputType;
import android.view.ViewGroup;
import android.webkit.CookieManager;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.TextView;
import android.widget.Toast;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.BufferedReader;
import java.io.InputStreamReader;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.util.ArrayList;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;
import java.util.Set;
import java.util.UUID;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/**
 * Receipts and bills print on the receipt printer set here (none set: Android's print screen).
 * Kitchen printers: each kitchen gets its own printer (Wi-Fi/network or Bluetooth), and its kitchen tickets
 * print there automatically. "All other kitchens" catches kitchens with no printer of their own.
 * Settings are kept on this phone.
 */
final class Printers {
    static final int BT_PERMISSION = 31;
    private static final String OTHER = "*";
    /** Receipts and bills (kitchen names never start with #). */
    private static final String RECEIPT = "#receipt";
    private static final UUID SPP = UUID.fromString("00001101-0000-1000-8000-00805F9B34FB");

    private final Activity act;
    private final String server;
    private final Handler ui = new Handler(Looper.getMainLooper());
    private final ExecutorService queue = Executors.newSingleThreadExecutor();
    private Runnable afterPermission;

    Printers(Activity act, String server) { this.act = act; this.server = server; }

    /* ------------------------------------------------------------------ saved settings */

    private SharedPreferences prefs() { return act.getSharedPreferences("gk", Context.MODE_PRIVATE); }

    private JSONObject cfg() {
        try { return new JSONObject(prefs().getString("printers", "{}")); } catch (Exception e) { return new JSONObject(); }
    }

    private void save(JSONObject c) { prefs().edit().putString("printers", c.toString()).apply(); }

    private static String key(String kitchen) { return kitchen == null ? "" : kitchen.trim().toLowerCase(); }

    private int cols() { return cfg().optInt("cols", 32); }

    /** The printers this phone has for a kitchen key (older versions kept one printer, newer ones a list). */
    private List<JSONObject> phonePrinters(String k) {
        List<JSONObject> out = new ArrayList<>();
        JSONObject map = cfg().optJSONObject("map");
        if (map == null) return out;
        JSONArray a = map.optJSONArray(k);
        if (a != null) { for (int i = 0; i < a.length(); i++) if (a.optJSONObject(i) != null) out.add(a.optJSONObject(i)); }
        else if (map.optJSONObject(k) != null) out.add(map.optJSONObject(k));
        return out;
    }

    /** The network printer set for this kitchen in the back office (Settings > Kitchens), if any. */
    private JSONObject sitePrinter(String kitchen) {
        JSONObject site = cfg().optJSONObject("site");
        JSONObject p = site == null ? null : site.optJSONObject(key(kitchen));
        if (p == null || p.optString("host").isEmpty()) return null;
        return p;
    }

    /** Where a kitchen's tickets go: its own printers on this phone, else the website's printer for it, else "all other kitchens". */
    private List<JSONObject> printersFor(String kitchen) {
        List<JSONObject> l = phonePrinters(key(kitchen));
        if (!l.isEmpty()) return l;
        JSONObject sp = sitePrinter(kitchen);
        if (sp != null) { l.add(sp); return l; }
        return phonePrinters(OTHER);
    }

    private void savePrinters(String k, List<JSONObject> list) {
        try {
            JSONObject c = cfg(), map = c.optJSONObject("map");
            if (map == null) map = new JSONObject();
            if (list.isEmpty()) map.remove(k);
            else { JSONArray a = new JSONArray(); for (JSONObject p : list) a.put(p); map.put(k, a); }
            c.put("map", map);
            save(c);
        } catch (Exception ignored) { }
    }

    private void addPrinter(String k, JSONObject p) {
        List<JSONObject> l = phonePrinters(k);
        for (int i = l.size() - 1; i >= 0; i--) if (same(l.get(i), p)) l.remove(i);
        l.add(p);
        savePrinters(k, l);
    }

    private static boolean same(JSONObject a, JSONObject b) {
        return a.optString("type").equals(b.optString("type")) && a.optString("host").equals(b.optString("host"))
                && a.optInt("port", 9100) == b.optInt("port", 9100) && a.optString("addr").equals(b.optString("addr"));
    }

    private static String describeAll(List<JSONObject> l) {
        if (l.isEmpty()) return describe(null);
        StringBuilder b = new StringBuilder();
        for (JSONObject p : l) b.append(b.length() == 0 ? "" : " + ").append(describe(p));
        return b.toString();
    }

    /** Keeps the back office's kitchen printers on the phone, so tickets print even before the settings are opened. */
    void refreshSite() {
        long last = prefs().getLong("siteAt", 0);
        if (System.currentTimeMillis() - last < 10 * 60 * 1000) return;
        prefs().edit().putLong("siteAt", System.currentTimeMillis()).apply();
        new Thread(() -> { try { storeSite(fetchKitchens()); } catch (Exception ignored) { } }).start();
    }

    private JSONArray fetchKitchens() throws Exception {
        HttpURLConnection c = (HttpURLConnection) new URL(server + "/Authentication/app_kitchens").openConnection();
        c.setConnectTimeout(8000); c.setReadTimeout(8000);
        String cookie = CookieManager.getInstance().getCookie(server);
        if (cookie != null) c.setRequestProperty("Cookie", cookie);
        c.setRequestProperty("Accept", "application/json");
        StringBuilder sb = new StringBuilder();
        try (BufferedReader in = new BufferedReader(new InputStreamReader(c.getInputStream(), "UTF-8"))) { String l; while ((l = in.readLine()) != null) sb.append(l); }
        JSONArray list = new JSONObject(sb.toString()).optJSONArray("kitchens");
        return list == null ? new JSONArray() : list;
    }

    private void storeSite(JSONArray list) {
        if (list.length() == 0) return;
        try {
            JSONObject site = new JSONObject();
            for (int i = 0; i < list.length(); i++) {
                JSONObject k = list.getJSONObject(i);
                String ip = k.optString("printer_ip", "").trim();
                if (ip.isEmpty() || "null".equals(ip)) continue;
                int port = 9100;
                try { port = Integer.parseInt(k.optString("printer_port", "9100").trim()); } catch (Exception ignored) { }
                site.put(key(k.optString("name")), new JSONObject().put("type", "net").put("host", ip).put("port", port)
                        .put("site", true).put("label", k.optString("printer_name")));
            }
            JSONObject c = cfg(); c.put("site", site); save(c);
        } catch (Exception ignored) { }
    }

    private void remember(String kitchen) {
        try {
            JSONObject c = cfg();
            JSONArray seen = c.optJSONArray("seen");
            if (seen == null) seen = new JSONArray();
            for (int i = 0; i < seen.length(); i++) if (key(seen.optString(i)).equals(key(kitchen))) return;
            seen.put(kitchen.trim());
            c.put("seen", seen);
            save(c);
        } catch (Exception ignored) { }
    }

    private static String describe(JSONObject p) {
        if (p == null) return "Not set (phone print screen)";
        if (p.optBoolean("site")) return "Wi-Fi · " + p.optString("host") + " (set on the website)";
        return "bt".equals(p.optString("type")) ? "Bluetooth · " + p.optString("label", p.optString("addr"))
                : "Wi-Fi · " + p.optString("host") + (p.optInt("port", 9100) != 9100 ? ":" + p.optInt("port") : "");
    }

    /* ------------------------------------------------------------------ kitchen tickets from the POS */

    /** Called by the page with the kitchen tickets; prints the ones that have a printer and returns their positions. */
    String handleKot(String json) {
        JSONArray printed = new JSONArray();
        List<String> missing = new ArrayList<>();
        try {
            JSONArray tickets = new JSONArray(json);
            for (int i = 0; i < tickets.length(); i++) {
                JSONObject t = tickets.getJSONObject(i);
                String kitchen = t.optString("kitchen");
                remember(kitchen);
                List<JSONObject> ps = printersFor(kitchen);
                if (ps.isEmpty()) { missing.add(kitchen); continue; }
                printed.put(i);
                for (JSONObject p : ps) print(kitchen, p, t);
            }
        } catch (Exception ignored) { }
        if (!missing.isEmpty()) ui.post(() -> Toast.makeText(act, "No printer set for " + String.join(", ", missing)
                + ". Tap the printer button to set one.", Toast.LENGTH_LONG).show());
        return printed.toString();
    }

    private void print(String kitchen, JSONObject p, JSONObject ticket) {
        final int cols = cols();
        queue.execute(() -> {
            try {
                send(p, EscPos.ticket(ticket, cols));
                ui.post(() -> Toast.makeText(act, "Kitchen ticket printed: " + kitchen, Toast.LENGTH_SHORT).show());
            } catch (Exception e) {
                ui.post(() -> failed(kitchen, p, ticket, e));
            }
        });
    }

    private void failed(String kitchen, JSONObject p, JSONObject ticket, Exception e) {
        if (act.isFinishing()) return;
        new AlertDialog.Builder(act).setTitle("Kitchen ticket not printed")
                .setMessage("The " + kitchen + " printer (" + describe(p) + ") did not print.\n\n" + reason(e))
                .setPositiveButton("Try again", (d, w) -> print(kitchen, p, ticket))
                .setNeutralButton("Print another way", (d, w) -> phonePrint(ticket))
                .setNegativeButton("Close", null).show();
    }

    /* ------------------------------------------------------------------ receipts and bills from the POS */

    /** Called by the page with a receipt's lines. "1" when a receipt printer takes it, else the page opens the print screen. */
    String handleReceipt(String json) {
        List<JSONObject> ps = phonePrinters(RECEIPT);
        if (ps.isEmpty()) return "0";
        try {
            JSONArray lines = new JSONArray(json);
            if (lines.length() == 0) return "0";
            for (JSONObject p : ps) printReceipt(p, lines);
            return "1";
        } catch (Exception e) { return "0"; }
    }

    private void printReceipt(JSONObject p, JSONArray lines) {
        final int cols = cols();
        queue.execute(() -> {
            try {
                send(p, EscPos.receipt(lines, cols));
                ui.post(() -> Toast.makeText(act, "Printed", Toast.LENGTH_SHORT).show());
            } catch (Exception e) {
                ui.post(() -> {
                    if (act.isFinishing()) return;
                    new AlertDialog.Builder(act).setTitle("Receipt not printed")
                            .setMessage("The receipt printer (" + describe(p) + ") did not print.\n\n" + reason(e))
                            .setPositiveButton("Try again", (d, w) -> printReceipt(p, lines))
                            .setNegativeButton("Close", null).show();
                });
            }
        });
    }

    private static String reason(Exception e) {
        String m = e.getMessage() == null ? "" : e.getMessage();
        if (e instanceof SecurityException) return "Allow \"Nearby devices\" for Gokatale POS in the phone settings.";
        if (m.contains("timed out") || m.contains("ETIMEDOUT")) return "The printer did not answer. Check it is on and on the same Wi-Fi as this phone.";
        if (m.contains("ECONNREFUSED") || m.contains("refused")) return "The printer refused the connection. Check the address and port (usually 9100).";
        if (m.contains("EHOSTUNREACH") || m.contains("ENETUNREACH")) return "The printer can't be reached. Is this phone on the restaurant's Wi-Fi?";
        if (m.contains("Bluetooth is off")) return "Bluetooth is off on this phone.";
        if (m.contains("read failed") || m.contains("socket might closed")) return "The Bluetooth printer did not connect. Check it is on and close to the phone.";
        return m.isEmpty() ? e.getClass().getSimpleName() : m;
    }

    @SuppressLint("MissingPermission")
    private void send(JSONObject p, byte[] data) throws Exception {
        if (!"bt".equals(p.optString("type"))) { EscPos.sendNetwork(p.optString("host"), p.optInt("port", 9100), data); return; }
        if (!btAllowed()) throw new SecurityException("bluetooth");
        BluetoothAdapter a = adapter();
        if (a == null || !a.isEnabled()) throw new IllegalStateException("Bluetooth is off");
        a.cancelDiscovery();
        BluetoothDevice dev = a.getRemoteDevice(p.optString("addr"));
        BluetoothSocket s;
        try { s = dev.createRfcommSocketToServiceRecord(SPP); s.connect(); }
        catch (Exception first) { s = dev.createInsecureRfcommSocketToServiceRecord(SPP); s.connect(); }
        try {
            OutputStream out = s.getOutputStream();
            out.write(data);
            out.flush();
            Thread.sleep(600); // let the printer take the last bytes before closing
        } finally { try { s.close(); } catch (Exception ignored) { } }
    }

    /** Fallback: the ticket through Android's print screen. */
    private void phonePrint(JSONObject t) {
        StringBuilder h = new StringBuilder("<html><body style='font-family:monospace;width:72mm'><h2 style='text-align:center'>")
                .append(Html.escapeHtml(t.optString("title"))).append("</h2>");
        JSONArray meta = t.optJSONArray("meta");
        if (meta != null) for (int i = 0; i < meta.length(); i++) h.append("<div style='text-align:center'><b>").append(Html.escapeHtml(meta.optString(i))).append("</b></div>");
        h.append("<p>").append(Html.escapeHtml(t.optString("info")).replace("&#10;", "\n").replace("\n", "<br>")).append("</p><hr>");
        JSONArray items = t.optJSONArray("items");
        if (items != null) for (int i = 0; i < items.length(); i++) {
            JSONObject it = items.optJSONObject(i);
            h.append("<div style='font-size:18px'><b>").append(Html.escapeHtml(it.optString("qty"))).append(" x ").append(Html.escapeHtml(it.optString("name"))).append("</b></div>");
            JSONArray mods = it.optJSONArray("mods"), ex = it.optJSONArray("extras");
            if (mods != null) for (int m = 0; m < mods.length(); m++) h.append("<div>&nbsp;&nbsp;+ ").append(Html.escapeHtml(mods.optString(m))).append("</div>");
            if (ex != null) for (int m = 0; m < ex.length(); m++) h.append("<div><b>&nbsp;&nbsp;&gt; ").append(Html.escapeHtml(ex.optString(m))).append("</b></div>");
        }
        h.append("<hr></body></html>");
        WebView w = new WebView(act);
        w.setWebViewClient(new WebViewClient() {
            @Override public void onPageFinished(WebView v, String url) {
                PrintManager pm = (PrintManager) act.getSystemService(Context.PRINT_SERVICE);
                pm.print("Kitchen ticket", v.createPrintDocumentAdapter("Kitchen ticket"), new PrintAttributes.Builder().build());
            }
        });
        w.loadDataWithBaseURL(null, h.toString(), "text/html", "UTF-8", null);
    }

    /* ------------------------------------------------------------------ settings screen */

    /** Opens the kitchen printer settings: the business's kitchens come from the website. */
    void open() {
        final Toast wait = Toast.makeText(act, "Loading kitchens…", Toast.LENGTH_SHORT);
        wait.show();
        new Thread(() -> {
            List<String> kitchens = new ArrayList<>();
            try {
                JSONArray list = fetchKitchens();
                storeSite(list);
                for (int i = 0; i < list.length(); i++) kitchens.add(list.getJSONObject(i).optString("name"));
            } catch (Exception ignored) { }
            ui.post(() -> showList(kitchens));
        }).start();
    }

    private void showList(List<String> fromSite) {
        if (act.isFinishing()) return;
        Map<String, String> names = new LinkedHashMap<>();
        for (String k : fromSite) if (!k.trim().isEmpty()) names.put(key(k), k.trim());
        JSONArray seen = cfg().optJSONArray("seen");
        if (seen != null) for (int i = 0; i < seen.length(); i++) if (!names.containsKey(key(seen.optString(i)))) names.put(key(seen.optString(i)), seen.optString(i));
        JSONObject map = cfg().optJSONObject("map");
        if (map != null) for (java.util.Iterator<String> it = map.keys(); it.hasNext(); ) { String k = it.next(); if (!k.equals(OTHER) && !k.equals(RECEIPT) && !names.containsKey(k)) names.put(k, k); }

        final List<String> keys = new ArrayList<>(names.keySet());
        final List<String> labels = new ArrayList<>();
        labels.add("Receipts and bills\n" + describeAll(phonePrinters(RECEIPT)));
        for (String k : keys) {
            List<JSONObject> own = phonePrinters(k);
            labels.add(names.get(k) + "\n" + (own.isEmpty() && sitePrinter(k) == null && !phonePrinters(OTHER).isEmpty()
                    ? "Uses: " + describeAll(phonePrinters(OTHER)) : describeAll(printersFor(k))));
        }
        keys.add(0, RECEIPT);
        keys.add(OTHER);
        labels.add("All other kitchens (default KOT printer)\n" + describeAll(phonePrinters(OTHER)));
        keys.add("#cols");
        labels.add("Paper width\n" + (cols() >= 48 ? "80 mm" : "58 mm"));

        TextView head = new TextView(act);
        head.setText(fromSite.isEmpty() && keys.size() <= 3
                ? "Tap Receipts and bills to add your receipt printer (Wi-Fi or Bluetooth). Sign in, then open this again to see your kitchens."
                : "Where things print: tap a line to add its printers (Wi-Fi or Bluetooth). Each order's items print at their own kitchen the moment it is placed, on every printer added there.");
        head.setPadding(dp(22), dp(8), dp(22), dp(4));

        new AlertDialog.Builder(act).setTitle("Printers")
                .setItems(labels.toArray(new String[0]), (d, w) -> {
                    String k = keys.get(w);
                    if (k.equals("#cols")) chooseWidth();
                    else choose(k, k.equals(OTHER) ? "All other kitchens" : k.equals(RECEIPT) ? "Receipts and bills" : names.get(k));
                })
                .setView(head)
                .setNegativeButton("Done", null).show();
    }

    private void chooseWidth() {
        String[] opts = {"58 mm (small)", "80 mm (wide)"};
        new AlertDialog.Builder(act).setTitle("Paper width")
                .setSingleChoiceItems(opts, cols() >= 48 ? 1 : 0, (d, w) -> {
                    try { JSONObject c = cfg(); c.put("cols", w == 1 ? 48 : 32); save(c); } catch (Exception ignored) { }
                    d.dismiss();
                    open();
                }).show();
    }

    private void choose(String k, String label) {
        final List<JSONObject> own = phonePrinters(k);
        final JSONObject site = k.equals(OTHER) || k.equals(RECEIPT) ? null : sitePrinter(k);
        final List<String> opts = new ArrayList<>();
        final List<Runnable> acts = new ArrayList<>();
        opts.add(own.isEmpty() ? "Add a Wi-Fi / network printer" : "Add another Wi-Fi / network printer");
        acts.add(() -> askNetwork(k, label, null));
        opts.add(own.isEmpty() ? "Add a Bluetooth printer" : "Add another Bluetooth printer");
        acts.add(() -> withBluetooth(() -> pickBluetooth(k, label)));
        for (JSONObject p : own) {
            opts.add("Test print · " + describe(p)); acts.add(() -> test(label, p));
            opts.add("Remove · " + describe(p)); acts.add(() -> { List<JSONObject> l = phonePrinters(k); for (int i = l.size() - 1; i >= 0; i--) if (same(l.get(i), p)) l.remove(i); savePrinters(k, l); open(); });
        }
        if (own.isEmpty() && site != null) { opts.add("Test print · " + describe(site)); acts.add(() -> test(label, site)); }
        String now = own.isEmpty() ? (site != null ? describe(site) : (k.equals(OTHER) || k.equals(RECEIPT) ? describe(null) : "Uses the default KOT printer")) : describeAll(own);
        new AlertDialog.Builder(act).setTitle(label + "\n" + now)
                .setItems(opts.toArray(new String[0]), (d, w) -> acts.get(w).run())
                .setNegativeButton("Back", (d, w) -> open()).show();
    }
    private void askNetwork(String k, String label, JSONObject current) {
        LinearLayout box = new LinearLayout(act);
        box.setOrientation(LinearLayout.VERTICAL);
        box.setPadding(dp(22), dp(8), dp(22), 0);
        TextView help = new TextView(act);
        help.setText("Printer address (IP), shown on the printer's self-test page. The port is usually 9100.");
        final EditText host = new EditText(act);
        host.setHint("e.g. 192.168.1.100");
        host.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_URI);
        final EditText port = new EditText(act);
        port.setHint("9100");
        port.setInputType(InputType.TYPE_CLASS_NUMBER);
        if (current != null && !"bt".equals(current.optString("type")) && !current.optBoolean("site")) { host.setText(current.optString("host")); port.setText(String.valueOf(current.optInt("port", 9100))); }
        box.addView(help);
        box.addView(host, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT));
        box.addView(port, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT));
        new AlertDialog.Builder(act).setTitle(label + ": Wi-Fi printer").setView(box)
                .setPositiveButton("Save and test", (d, w) -> {
                    String h = host.getText().toString().trim();
                    if (h.isEmpty()) { Toast.makeText(act, "Type the printer address.", Toast.LENGTH_SHORT).show(); return; }
                    int pt = 9100;
                    try { pt = Integer.parseInt(port.getText().toString().trim()); } catch (Exception ignored) { }
                    try {
                        JSONObject p = new JSONObject().put("type", "net").put("host", h).put("port", pt);
                        addPrinter(k, p);
                        test(label, p);
                    } catch (Exception ignored) { }
                    open();
                })
                .setNegativeButton("Cancel", null).show();
    }

    private boolean btAllowed() {
        return Build.VERSION.SDK_INT < 31 || act.checkSelfPermission(Manifest.permission.BLUETOOTH_CONNECT) == PackageManager.PERMISSION_GRANTED;
    }

    private BluetoothAdapter adapter() {
        BluetoothManager m = (BluetoothManager) act.getSystemService(Context.BLUETOOTH_SERVICE);
        return m == null ? null : m.getAdapter();
    }

    private void withBluetooth(Runnable r) {
        if (btAllowed()) { r.run(); return; }
        afterPermission = r;
        act.requestPermissions(new String[]{Manifest.permission.BLUETOOTH_CONNECT}, BT_PERMISSION);
    }

    /** From MainActivity.onRequestPermissionsResult. */
    void permissionResult(boolean granted) {
        Runnable r = afterPermission;
        afterPermission = null;
        if (granted && r != null) r.run();
        else if (!granted) Toast.makeText(act, "Bluetooth printers need the \"Nearby devices\" permission.", Toast.LENGTH_LONG).show();
    }

    @SuppressLint("MissingPermission")
    private void pickBluetooth(String k, String label) {
        BluetoothAdapter a = adapter();
        if (a == null) { Toast.makeText(act, "This phone has no Bluetooth.", Toast.LENGTH_LONG).show(); return; }
        if (!a.isEnabled()) { Toast.makeText(act, "Turn on Bluetooth, then try again.", Toast.LENGTH_LONG).show(); return; }
        Set<BluetoothDevice> bonded = a.getBondedDevices();
        final List<BluetoothDevice> devs = new ArrayList<>(bonded == null ? new ArrayList<>() : bonded);
        if (devs.isEmpty()) {
            new AlertDialog.Builder(act).setTitle("No paired printers")
                    .setMessage("Turn the printer on, pair it in the phone's Bluetooth settings (the PIN is often 0000 or 1234), then come back here.")
                    .setPositiveButton("OK", null).show();
            return;
        }
        String[] names = new String[devs.size()];
        for (int i = 0; i < devs.size(); i++) names[i] = (devs.get(i).getName() == null ? "Device" : devs.get(i).getName()) + "\n" + devs.get(i).getAddress();
        new AlertDialog.Builder(act).setTitle(label + ": Bluetooth printer")
                .setItems(names, (d, w) -> {
                    BluetoothDevice dev = devs.get(w);
                    try {
                        JSONObject p = new JSONObject().put("type", "bt").put("addr", dev.getAddress()).put("label", dev.getName() == null ? dev.getAddress() : dev.getName());
                        addPrinter(k, p);
                        test(label, p);
                    } catch (Exception ignored) { }
                    open();
                })
                .setNegativeButton("Cancel", null).show();
    }

    private void test(String label, JSONObject p) {
        final int cols = cols();
        Toast.makeText(act, "Sending a test ticket…", Toast.LENGTH_SHORT).show();
        queue.execute(() -> {
            try {
                send(p, EscPos.test(label, describe(p), cols));
                ui.post(() -> Toast.makeText(act, "Test ticket sent to " + label, Toast.LENGTH_SHORT).show());
            } catch (Exception e) {
                ui.post(() -> new AlertDialog.Builder(act).setTitle("Test print failed").setMessage(reason(e)).setPositiveButton("OK", null).show());
            }
        });
    }

    private int dp(int v) { return Math.round(v * act.getResources().getDisplayMetrics().density); }
}
