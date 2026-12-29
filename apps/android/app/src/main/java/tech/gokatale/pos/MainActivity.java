package tech.gokatale.pos;

import android.annotation.SuppressLint;
import android.app.Activity;
import android.app.AlertDialog;
import android.app.Dialog;
import android.app.DownloadManager;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.content.SharedPreferences;
import android.graphics.Color;
import android.net.Uri;
import android.os.Bundle;
import android.os.Environment;
import android.os.Handler;
import android.os.Looper;
import android.os.Message;
import android.print.PrintAttributes;
import android.print.PrintManager;
import android.provider.Settings;
import android.view.ViewGroup;
import android.view.Window;
import android.webkit.CookieManager;
import android.webkit.JavascriptInterface;
import android.webkit.URLUtil;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.Toast;

import org.json.JSONObject;

import java.io.BufferedReader;
import java.io.InputStreamReader;
import java.net.HttpURLConnection;
import java.net.URL;
import java.net.URLEncoder;
import java.util.UUID;

/**
 * Gokatale POS for Android: the Gokatale website (same features and rights as on the web) in an app, plus
 * printing (receipts and kitchen tickets straight to their own Wi-Fi or Bluetooth printers, see Printers; anything
 * else through Android print), WhatsApp/phone links opening the right app, file pick for photos and imports, downloads,
 * a no-internet screen, and update checks against Super admin > App versions.
 */
public class MainActivity extends Activity {
    private static final int PICK_FILE = 7;
    private final Handler ui = new Handler(Looper.getMainLooper());
    private WebView web;
    private Dialog popup;
    private ValueCallback<Uri[]> fileCallback;
    private String lastUrl;
    private Printers printers;

    private String server() { return BuildConfig.SERVER; }
    private String home() { return server() + "/Authentication/index"; }

    /** A page asked for by a home-screen shortcut (Online orders, Sell, Back office); null for a normal start. */
    private String shortcut(android.content.Intent i) {
        String p = i == null ? null : i.getStringExtra("path");
        return p != null && p.matches("[A-Za-z0-9_/-]{1,60}") ? server() + "/" + p : null;
    }

    @Override protected void onNewIntent(android.content.Intent i) {
        super.onNewIntent(i);
        String u = shortcut(i);
        if (u != null && web != null) web.loadUrl(u);
    }

    private boolean sameSite(String url) {
        try { return Uri.parse(url).getHost() != null && Uri.parse(url).getHost().equalsIgnoreCase(Uri.parse(server()).getHost()); }
        catch (Exception e) { return false; }
    }

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        CookieManager.getInstance().setAcceptCookie(true);
        printers = new Printers(this, server());
        web = makeWebView();
        CookieManager.getInstance().setAcceptThirdPartyCookies(web, true);
        setContentView(web);
        String start = shortcut(getIntent());
        if (start != null) web.loadUrl(start); else if (state != null) web.restoreState(state); else web.loadUrl(home());
        ui.postDelayed(this::checkUpdate, 8000);
    }

    @Override protected void onSaveInstanceState(Bundle out) { super.onSaveInstanceState(out); web.saveState(out); }
    @Override protected void onPause() { super.onPause(); CookieManager.getInstance().flush(); }

    @SuppressLint({"SetJavaScriptEnabled", "AddJavascriptInterface"})
    private WebView makeWebView() {
        WebView w = new WebView(this);
        w.setBackgroundColor(Color.WHITE);
        WebSettings s = w.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        s.setDatabaseEnabled(true);
        s.setLoadWithOverviewMode(true);
        s.setUseWideViewPort(true);
        s.setBuiltInZoomControls(true);
        s.setDisplayZoomControls(false);
        // Very large phone font settings push the till buttons off the screen; keep text within 110%.
        s.setTextZoom(Math.min(s.getTextZoom(), 110));
        s.setSupportMultipleWindows(true);
        s.setJavaScriptCanOpenWindowsAutomatically(true);
        s.setMediaPlaybackRequiresUserGesture(false);
        s.setUserAgentString(s.getUserAgentString() + " GokatalePOS-Android/" + BuildConfig.VERSION_NAME);
        w.addJavascriptInterface(new Bridge(w), "GokataleAndroid");
        w.setWebViewClient(new Client());
        w.setWebChromeClient(new Chrome());
        w.setDownloadListener((url, ua, disposition, mime, length) -> download(url, ua, disposition, mime));
        return w;
    }

    /* ----------------------------------------------------------------- page hooks */

    private String hookJs;
    /** assets/hook.js: printing, kitchen tickets to kitchen printers, printer settings button. */
    private String hook() {
        if (hookJs == null) {
            try (java.io.InputStream in = getAssets().open("hook.js")) {
                java.io.ByteArrayOutputStream b = new java.io.ByteArrayOutputStream(); byte[] buf = new byte[8192]; int n;
                while ((n = in.read(buf)) > 0) b.write(buf, 0, n);
                hookJs = b.toString("UTF-8");
            } catch (Exception e) { hookJs = ""; }
        }
        return hookJs;
    }

    private class Client extends WebViewClient {
        @Override public void onPageFinished(WebView v, String url) {
            if (url != null && url.startsWith("http")) lastUrl = url;
            v.evaluateJavascript(hook(), null);
            if (url != null && sameSite(url) && !url.contains("/Authentication/index")) printers.refreshSite();
        }
        @Override public boolean shouldOverrideUrlLoading(WebView v, WebResourceRequest r) { return outside(r.getUrl().toString()); }
        @Override public void onReceivedError(WebView v, WebResourceRequest r, WebResourceError e) {
            if (r.isForMainFrame() && v == web) v.loadUrl("file:///android_asset/offline.html");
        }
    }

    /** Links that leave the site (WhatsApp, phone, email, maps, other websites) open in their own app. */
    private boolean outside(String url) {
        if (url.startsWith("file:///android_asset/") || url.startsWith("about:") || url.startsWith("javascript:") || url.startsWith("blob:") || url.startsWith("data:")) return false;
        if ((url.startsWith("http://") || url.startsWith("https://")) && sameSite(url)) return false;
        try {
            Intent i = url.startsWith("intent:") ? Intent.parseUri(url, Intent.URI_INTENT_SCHEME) : new Intent(Intent.ACTION_VIEW, Uri.parse(url));
            i.addCategory(Intent.CATEGORY_BROWSABLE);
            startActivity(i);
        } catch (Exception e) { Toast.makeText(this, "No app on this phone can open that link.", Toast.LENGTH_SHORT).show(); }
        return true;
    }

    private class Chrome extends WebChromeClient {
        // Receipt and kitchen-ticket pop-ups (window.open) open in a full-screen sheet; their print() prints them.
        @Override public boolean onCreateWindow(WebView v, boolean dialog, boolean user, Message msg) {
            WebView child = makeWebView();
            child.setWebViewClient(new WebViewClient() {
                @Override public void onPageFinished(WebView c, String url) { c.evaluateJavascript(hook(), null); }
                @Override public boolean shouldOverrideUrlLoading(WebView c, WebResourceRequest r) {
                    String u = r.getUrl().toString();
                    if (sameSite(u)) { closePopup(); web.loadUrl(u); return true; }
                    return outside(u);
                }
            });
            closePopup();
            popup = new Dialog(MainActivity.this, android.R.style.Theme_Material_Light_NoActionBar);
            popup.requestWindowFeature(Window.FEATURE_NO_TITLE);
            popup.setContentView(child, new ViewGroup.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));
            popup.setOnDismissListener(d -> child.destroy());
            popup.show();
            ((WebView.WebViewTransport) msg.obj).setWebView(child);
            msg.sendToTarget();
            return true;
        }
        @Override public void onCloseWindow(WebView w) { closePopup(); }
        @Override public boolean onShowFileChooser(WebView v, ValueCallback<Uri[]> cb, FileChooserParams p) {
            if (fileCallback != null) fileCallback.onReceiveValue(null);
            fileCallback = cb;
            try { startActivityForResult(p.createIntent(), PICK_FILE); }
            catch (ActivityNotFoundException e) { fileCallback = null; return false; }
            return true;
        }
    }

    private void closePopup() { if (popup != null && popup.isShowing()) popup.dismiss(); popup = null; }

    @Override
    protected void onActivityResult(int req, int res, Intent data) {
        if (req == PICK_FILE && fileCallback != null) {
            fileCallback.onReceiveValue(WebChromeClient.FileChooserParams.parseResult(res, data));
            fileCallback = null;
        } else super.onActivityResult(req, res, data);
    }

    /** Called from pages: window.print() and the no-internet screen's retry. */
    private class Bridge {
        private final WebView view;
        Bridge(WebView v) { view = v; }
        @JavascriptInterface public void print(String title) {
            ui.post(() -> {
                PrintManager pm = (PrintManager) getSystemService(PRINT_SERVICE);
                String name = (title == null || title.trim().isEmpty() ? "Gokatale" : title.trim()).replaceAll("[^A-Za-z0-9 _:#-]", "");
                PrintAttributes attrs = new PrintAttributes.Builder().setMediaSize(PrintAttributes.MediaSize.UNKNOWN_PORTRAIT)
                        .setMinMargins(PrintAttributes.Margins.NO_MARGINS).build();
                pm.print(name, view.createPrintDocumentAdapter(name), attrs);
            });
        }
        @JavascriptInterface public void retry() { ui.post(() -> web.loadUrl(lastUrl != null ? lastUrl : home())); }
        @JavascriptInterface public String version() { return BuildConfig.VERSION_NAME; }
        /** Kitchen tickets read from a KOT pop-up; returns the ones sent to kitchen printers. */
        @JavascriptInterface public String kot(String json) { return printers.handleKot(json); }
        /** A receipt or bill read from the page; "1" when it goes to the receipt printer. */
        @JavascriptInterface public String receipt(String json) { return printers.handleReceipt(json); }
        @JavascriptInterface public void printers() { ui.post(() -> printers.open()); }
    }

    @Override
    public void onRequestPermissionsResult(int req, String[] perms, int[] res) {
        if (req == Printers.BT_PERMISSION) printers.permissionResult(res.length > 0 && res[0] == android.content.pm.PackageManager.PERMISSION_GRANTED);
        else super.onRequestPermissionsResult(req, perms, res);
    }

    @Override
    public void onBackPressed() {
        if (popup != null && popup.isShowing()) { closePopup(); return; }
        if (web.canGoBack()) web.goBack(); else super.onBackPressed();
    }

    /* ----------------------------------------------------------------- downloads (reports, exports) */

    private void download(String url, String ua, String disposition, String mime) {
        try {
            if (url.startsWith("blob:") || url.startsWith("data:")) { Toast.makeText(this, "This file can be downloaded on a computer.", Toast.LENGTH_LONG).show(); return; }
            DownloadManager.Request r = new DownloadManager.Request(Uri.parse(url));
            String name = URLUtil.guessFileName(url, disposition, mime);
            r.addRequestHeader("Cookie", CookieManager.getInstance().getCookie(url));
            r.addRequestHeader("User-Agent", ua);
            r.setMimeType(mime);
            r.setTitle(name);
            r.setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED);
            r.setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, name);
            ((DownloadManager) getSystemService(DOWNLOAD_SERVICE)).enqueue(r);
            Toast.makeText(this, "Downloading " + name, Toast.LENGTH_SHORT).show();
        } catch (Exception e) { outside(url); }
    }

    /* ----------------------------------------------------------------- updates */

    private String deviceId() {
        SharedPreferences p = getSharedPreferences("gk", MODE_PRIVATE);
        String id = p.getString("device", null);
        if (id == null) { id = UUID.randomUUID().toString(); p.edit().putString("device", id).apply(); }
        return id;
    }

    private void checkUpdate() {
        final String id = deviceId();
        new Thread(() -> {
            try {
                URL u = new URL(server() + "/api/v1/app/update?platform=android&version=" + URLEncoder.encode(BuildConfig.VERSION_NAME, "UTF-8")
                        + "&device_id=" + URLEncoder.encode(id, "UTF-8"));
                HttpURLConnection c = (HttpURLConnection) u.openConnection();
                c.setConnectTimeout(10000); c.setReadTimeout(10000);
                c.setRequestProperty("Accept", "application/json");
                StringBuilder sb = new StringBuilder();
                try (BufferedReader in = new BufferedReader(new InputStreamReader(c.getInputStream(), "UTF-8"))) { String l; while ((l = in.readLine()) != null) sb.append(l); }
                JSONObject j = new JSONObject(sb.toString());
                if (!j.optBoolean("update_available")) return;
                JSONObject latest = j.getJSONObject("latest");
                final String ver = latest.optString("version"), link = latest.optString("download_url"), notes = latest.optString("notes", "");
                final boolean forced = j.optBoolean("mandatory");
                if (link.isEmpty()) return;
                ui.post(() -> {
                    AlertDialog.Builder b = new AlertDialog.Builder(this).setTitle("Update available")
                            .setMessage("Gokatale POS " + ver + " is ready.\n\n" + (notes.length() > 400 ? notes.substring(0, 400) + "…" : notes)
                                    + "\n\nTap Update, open the downloaded file and tap Install. Your account and settings stay.")
                            .setPositiveButton("Update", (d, w) -> startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(link))))
                            .setCancelable(!forced);
                    if (!forced) b.setNegativeButton("Later", null);
                    if (!isFinishing()) b.show();
                });
            } catch (Exception ignored) { }
        }).start();
    }
}
