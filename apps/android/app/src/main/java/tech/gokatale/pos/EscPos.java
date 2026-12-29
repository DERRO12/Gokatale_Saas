package tech.gokatale.pos;

import java.io.ByteArrayOutputStream;
import java.io.OutputStream;
import java.net.InetSocketAddress;
import java.net.Socket;
import java.nio.charset.StandardCharsets;
import java.text.Normalizer;
import java.util.ArrayList;
import java.util.List;

import org.json.JSONArray;
import org.json.JSONObject;

/** Kitchen tickets as ESC/POS commands for thermal printers (58 mm = 32 characters, 80 mm = 48), and network sending. */
public final class EscPos {
    private EscPos() { }

    private static final byte ESC = 0x1B, GS = 0x1D;

    /** Builds one kitchen ticket from what the page read: {title, meta[], info, items[{name, qty, extras[], mods[]}]}. */
    public static byte[] ticket(JSONObject t, int cols) {
        ByteArrayOutputStream o = new ByteArrayOutputStream();
        cmd(o, ESC, '@');                                  // reset
        cmd(o, ESC, 't', 0);                               // plain characters
        cmd(o, ESC, 'a', 1);                               // centre
        cmd(o, GS, '!', 0x11); cmd(o, ESC, 'E', 1);        // big and bold
        for (String l : wrap(t.optString("title").toUpperCase(), cols / 2)) line(o, l);
        cmd(o, GS, '!', 0);
        JSONArray meta = t.optJSONArray("meta");
        if (meta != null) for (int i = 0; i < meta.length(); i++) for (String l : wrap(meta.optString(i), cols)) line(o, l);
        cmd(o, ESC, 'E', 0);
        cmd(o, ESC, 'a', 0);                               // left
        String info = t.optString("info");
        if (!info.isEmpty()) for (String part : info.split("\n")) for (String l : wrap(part, cols)) line(o, l);
        line(o, repeat('-', cols));
        JSONArray items = t.optJSONArray("items");
        if (items != null) for (int i = 0; i < items.length(); i++) {
            JSONObject it = items.optJSONObject(i);
            if (it == null) continue;
            String qty = it.optString("qty").trim();
            cmd(o, ESC, 'E', 1); cmd(o, GS, '!', 0x01);    // bold, tall
            List<String> name = wrap((qty.isEmpty() ? "" : qty + " x ") + it.optString("name"), cols);
            for (String l : name) line(o, l);
            cmd(o, GS, '!', 0); cmd(o, ESC, 'E', 0);
            JSONArray mods = it.optJSONArray("mods");
            if (mods != null) for (int m = 0; m < mods.length(); m++) for (String l : wrap("  + " + mods.optString(m), cols)) line(o, l);
            JSONArray extras = it.optJSONArray("extras");
            if (extras != null) for (int e = 0; e < extras.length(); e++) {
                cmd(o, ESC, 'E', 1);
                for (String l : wrap("  > " + extras.optString(e), cols)) line(o, l);
                cmd(o, ESC, 'E', 0);
            }
        }
        line(o, repeat('-', cols));
        cmd(o, ESC, 'd', 4);                               // feed
        cmd(o, GS, 'V', 66, 0);                            // cut (printers without a cutter ignore it)
        return o.toByteArray();
    }

    /** A receipt or bill from the lines the page read: {l, r, c, b, big}, {hr: 1} or {qr: "text"}. */
    public static byte[] receipt(JSONArray lines, int cols) {
        ByteArrayOutputStream o = new ByteArrayOutputStream();
        cmd(o, ESC, '@');
        cmd(o, ESC, 't', 0);
        for (int i = 0; i < lines.length(); i++) {
            JSONObject t = lines.optJSONObject(i);
            if (t == null) continue;
            if (t.optInt("hr") == 1) { line(o, repeat('-', cols)); continue; }
            String qr = t.optString("qr");
            if (!qr.isEmpty()) { qr(o, qr); continue; }
            String l = t.optString("l"), r = ascii(t.optString("r")).trim();
            boolean big = t.optInt("big") == 1 && r.isEmpty(), centre = t.optInt("c") == 1 && r.isEmpty();
            cmd(o, ESC, 'a', centre ? 1 : 0);
            cmd(o, ESC, 'E', t.optInt("b") == 1 || big ? 1 : 0);
            if (big) cmd(o, GS, '!', 0x11);
            if (r.isEmpty()) for (String x : wrap(l, big ? cols / 2 : cols)) line(o, x);
            else for (String x : leftRight(l, r, cols)) line(o, x);
            if (big) cmd(o, GS, '!', 0);
            cmd(o, ESC, 'E', 0);
        }
        cmd(o, ESC, 'a', 0);
        cmd(o, ESC, 'd', 4);
        cmd(o, GS, 'V', 66, 0);
        return o.toByteArray();
    }

    /** "Pilau 1 X 12,000      12,000": the amount stays at the right edge, a long name wraps before it. */
    static List<String> leftRight(String l, String r, int cols) {
        List<String> out = new ArrayList<>();
        if (r.length() > cols / 2) {                       // no room side by side
            if (!l.trim().isEmpty()) out.addAll(wrap(l, cols));
            for (String x : wrap(r, cols)) out.add(repeat(' ', cols - x.length()) + x);
            return out;
        }
        List<String> left = wrap(l, cols - r.length() - 1);
        for (int i = 0; i < left.size(); i++) {
            String x = left.get(i);
            out.add(i < left.size() - 1 ? x : x + repeat(' ', cols - x.length() - r.length()) + r);
        }
        return out;
    }

    /** QR code drawn by the printer itself (GS ( k). */
    private static void qr(ByteArrayOutputStream o, String text) {
        byte[] d = text.getBytes(StandardCharsets.UTF_8);
        int n = d.length + 3;
        cmd(o, ESC, 'a', 1);
        cmd(o, GS, '(', 'k', 4, 0, 49, 65, 50, 0);         // model 2
        cmd(o, GS, '(', 'k', 3, 0, 49, 67, 5);             // dot size
        cmd(o, GS, '(', 'k', 3, 0, 49, 69, 48);            // error correction L
        cmd(o, GS, '(', 'k', n & 255, n >> 8, 49, 80, 48);
        o.write(d, 0, d.length);
        cmd(o, GS, '(', 'k', 3, 0, 49, 81, 48);            // print
        o.write('\n');
    }

    /** Short ticket for "Test print" in the settings. */
    public static byte[] test(String kitchen, String printer, int cols) {
        try {
            JSONObject t = new JSONObject().put("title", "Test: " + kitchen)
                    .put("meta", new JSONArray().put("Gokatale POS").put(printer))
                    .put("info", "If you can read this, kitchen tickets for " + kitchen + " will print here automatically.")
                    .put("items", new JSONArray().put(new JSONObject().put("qty", "1").put("name", "Test item")
                            .put("mods", new JSONArray().put("Extra")).put("extras", new JSONArray().put("Note: no onions"))));
            return ticket(t, cols);
        } catch (Exception e) { return new byte[0]; }
    }

    /** Sends bytes to a network printer (raw port, usually 9100). */
    public static void sendNetwork(String host, int port, byte[] data) throws Exception {
        try (Socket s = new Socket()) {
            s.connect(new InetSocketAddress(host, port), 5000);
            s.setSoTimeout(8000);
            OutputStream out = s.getOutputStream();
            out.write(data);
            out.flush();
        }
    }

    /* ------------------------------------------------------------ text helpers */

    private static void cmd(ByteArrayOutputStream o, int... b) { for (int x : b) o.write(x); }

    private static void line(ByteArrayOutputStream o, String s) {
        byte[] b = ascii(s).getBytes(StandardCharsets.US_ASCII);
        o.write(b, 0, b.length);
        o.write('\n');
    }

    /** Thermal printers' basic character set: accents removed, other symbols replaced. */
    static String ascii(String s) {
        String n = Normalizer.normalize(s == null ? "" : s, Normalizer.Form.NFD).replaceAll("\\p{M}", "");
        n = n.replace('’', '\'').replace('‘', '\'').replace('“', '"').replace('”', '"')
                .replace('–', '-').replace('—', '-').replace('×', 'x').replace('·', '-').replace(' ', ' ');
        StringBuilder b = new StringBuilder();
        for (char c : n.toCharArray()) b.append(c >= 32 && c < 127 ? c : '?');
        return b.toString();
    }

    /** Wraps at word ends; leading spaces (indent) are kept on every line. */
    static List<String> wrap(String s, int cols) {
        List<String> out = new ArrayList<>();
        String t = ascii(s).replaceAll("\\s+$", "");
        int ind = 0;
        while (ind < t.length() && t.charAt(ind) == ' ') ind++;
        String pad = t.substring(0, Math.min(ind, 6)), rest = t.trim();
        int width = Math.max(8, cols - pad.length());
        while (rest.length() > width) {
            int cut = rest.lastIndexOf(' ', width);
            if (cut < width / 2) cut = width;
            out.add(pad + rest.substring(0, cut).trim());
            rest = rest.substring(cut).trim();
        }
        if (!rest.isEmpty() || out.isEmpty()) out.add(pad + rest);
        return out;
    }

    private static String repeat(char c, int n) { StringBuilder b = new StringBuilder(); for (int i = 0; i < n; i++) b.append(c); return b.toString(); }
}
