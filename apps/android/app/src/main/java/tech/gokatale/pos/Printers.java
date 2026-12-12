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
 * Kitchen printers: each kitchen gets its own printer (Wi-Fi/network or Bluetooth), and its kitchen tickets
 * print there automatically. "All other kitchens" catches kitchens with no printer of their own.
 * Settings are kept on this phone.
 */
final class Printers {
    static final int BT_PERMISSION = 31;
    private static final String OTHER = "*";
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

    private JSONObject printerFor(String kitchen) {
        JSONObject map = cfg().optJSONObject("map");
        if (map == null) return null;
        JSONObject p = map.optJSONObject(key(kitchen));
        return p != null ? p : map.optJSONObject(OTHER);
    }

    private void setPrinter(String k, JSONObject p) {
        try {
            JSONObject c = cfg(), map = c.optJSONObject("map");
            if (map == null) map = new JSONObject();
            if (p == null) map.remove(k); else map.put(k, p);
            c.put("map", map);
            save(c);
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
                JSONObject p = printerFor(kitchen);
                if (p == null) { missing.add(kitchen); continue; }
                printed.put(i);
                print(kitchen, p, t);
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
        h.append("<p>").append(Html.escapeHtml(t.optString("info"))).append("</p><hr>");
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
                HttpURLConnection c = (HttpURLConnection) new URL(server + "/Authentication/app_kitchens").openConnection();
                c.setConnectTimeout(8000); c.setReadTimeout(8000);
                String cookie = CookieManager.getInstance().getCookie(server);
                if (cookie != null) c.setRequestProperty("Cookie", cookie);
                c.setRequestProperty("Accept", "application/json");
                StringBuilder sb = new StringBuilder();
                try (BufferedReader in = new BufferedReader(new InputStreamReader(c.getInputStream(), "UTF-8"))) { String l; while ((l = in.readLine()) != null) sb.append(l); }
                JSONArray list = new JSONObject(sb.toString()).optJSONArray("kitchens");
                if (list != null) for (int i = 0; i < list.length(); i++) kitchens.add(list.getJSONObject(i).optString("name"));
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
        if (map != null) for (java.util.Iterator<String> it = map.keys(); it.hasNext(); ) { String k = it.next(); if (!k.equals(OTHER) && !names.containsKey(k)) names.put(k, k); }

        final List<String> keys = new ArrayList<>(names.keySet());
        final List<String> labels = new ArrayList<>();
        for (String k : keys) labels.add(names.get(k) + "\n" + describe(map == null ? null : map.optJSONObject(k)));
        keys.add(OTHER);
        labels.add("All other kitchens\n" + describe(map == null ? null : map.optJSONObject(OTHER)));
        keys.add("#cols");
        labels.add("Paper width\n" + (cols() >= 48 ? "80 mm" : "58 mm"));

        TextView head = new TextView(act);
        head.setText(fromSite.isEmpty() && keys.size() <= 2
                ? "Sign in, then open this again to see your kitchens. Kitchens also appear here after their first ticket."
                : "Tap a kitchen to choose its printer. Its kitchen tickets then print there automatically.");
        head.setPadding(dp(22), dp(8), dp(22), dp(4));

        new AlertDialog.Builder(act).setTitle("Kitchen printers")
                .setItems(labels.toArray(new String[0]), (d, w) -> {
                    String k = keys.get(w);
                    if (k.equals("#cols")) chooseWidth();
                    else choose(k, k.equals(OTHER) ? "All other kitchens" : names.get(k));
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
        JSONObject current = cfg().optJSONObject("map") == null ? null : cfg().optJSONObject("map").optJSONObject(k);
        List<String> opts = new ArrayList<>();
        opts.add("Wi-Fi / network printer");
        opts.add("Bluetooth printer");
        if (current != null) { opts.add("Test print"); opts.add("Remove printer"); }
        new AlertDialog.Builder(act).setTitle(label + "\n" + describe(current))
                .setItems(opts.toArray(new String[0]), (d, w) -> {
                    if (w == 0) askNetwork(k, label, current);
                    else if (w == 1) withBluetooth(() -> pickBluetooth(k, label));
                    else if (w == 2) test(label, current);
                    else { setPrinter(k, null); open(); }
                })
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
        if (current != null && !"bt".equals(current.optString("type"))) { host.setText(current.optString("host")); port.setText(String.valueOf(current.optInt("port", 9100))); }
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
                        setPrinter(k, p);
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
                        setPrinter(k, p);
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
