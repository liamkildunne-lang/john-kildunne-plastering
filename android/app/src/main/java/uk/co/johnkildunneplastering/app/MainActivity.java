package uk.co.johnkildunneplastering.app;

import android.Manifest;
import android.annotation.SuppressLint;
import android.app.Activity;
import android.app.DownloadManager;
import android.content.ClipData;
import android.content.ContentResolver;
import android.content.Context;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.database.Cursor;
import android.graphics.Color;
import android.graphics.Insets;
import android.graphics.Typeface;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Environment;
import android.os.Handler;
import android.os.Looper;
import android.print.PrintAttributes;
import android.print.PrintDocumentAdapter;
import android.print.PrintManager;
import android.provider.ContactsContract;
import android.provider.MediaStore;
import android.util.TypedValue;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.view.WindowInsets;
import android.view.WindowInsetsController;
import android.webkit.CookieManager;
import android.webkit.JavascriptInterface;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.Button;
import android.widget.FrameLayout;
import android.widget.LinearLayout;
import android.widget.TextView;
import android.widget.Toast;

import org.json.JSONObject;

import java.io.BufferedInputStream;
import java.io.File;
import java.io.FileOutputStream;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.util.ArrayList;
import java.util.List;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

public class MainActivity extends Activity {

    private static final String BASE_ORIGIN = "https://johnkildunneplastering.co.uk";
    private static final String APP_URL = BASE_ORIGIN + "/app/index.html";
    private static final String ALLOWED_HOST = "johnkildunneplastering.co.uk";

    private static final int REQ_FILE_CHOOSER = 1001;
    private static final int REQ_PICK_CONTACT = 1002;
    private static final int REQ_PERM_CONTACTS = 2001;
    private static final int REQ_PERM_CAMERA = 2002;

    private static final Pattern UK_POSTCODE_RE = Pattern.compile(
            "\\b([A-Z]{1,2}\\d[A-Z\\d]?\\s*\\d[A-Z]{2})\\b", Pattern.CASE_INSENSITIVE);

    private WebView webView;
    private LinearLayout offlineView;
    private ValueCallback<Uri[]> fileCallback;
    private Uri pendingCameraUri;
    private boolean pendingCameraAfterPerm = false;
    private WebChromeClient.FileChooserParams pendingChooserParams;
    private final Handler mainHandler = new Handler(Looper.getMainLooper());

    @SuppressLint("SetJavaScriptEnabled")
    @Override
    protected void onCreate(Bundle savedInstanceState) {
        super.onCreate(savedInstanceState);

        FrameLayout root = new FrameLayout(this);
        root.setBackgroundColor(Color.parseColor("#022312"));

        if (Build.VERSION.SDK_INT >= 30) {
            getWindow().setDecorFitsSystemWindows(false);
            root.setOnApplyWindowInsetsListener((v, insets) -> {
                Insets sys = insets.getInsets(
                        WindowInsets.Type.systemBars() | WindowInsets.Type.displayCutout());
                Insets ime = insets.getInsets(WindowInsets.Type.ime());
                v.setPadding(sys.left, sys.top, sys.right, Math.max(sys.bottom, ime.bottom));
                return WindowInsets.CONSUMED;
            });
        }

        webView = new WebView(this);
        webView.setBackgroundColor(Color.parseColor("#faf8f4"));
        root.addView(webView, new FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT,
                ViewGroup.LayoutParams.MATCH_PARENT));

        offlineView = buildOfflineView();
        offlineView.setVisibility(View.GONE);
        root.addView(offlineView, new FrameLayout.LayoutParams(
                ViewGroup.LayoutParams.MATCH_PARENT,
                ViewGroup.LayoutParams.MATCH_PARENT));

        setContentView(root);

        if (Build.VERSION.SDK_INT >= 30) {
            WindowInsetsController controller = getWindow().getInsetsController();
            if (controller != null) {
                controller.setSystemBarsAppearance(
                        0,
                        WindowInsetsController.APPEARANCE_LIGHT_STATUS_BARS
                                | WindowInsetsController.APPEARANCE_LIGHT_NAVIGATION_BARS);
            }
            root.requestApplyInsets();
        }

        configureWebView();

        if (!handleIncomingIntent(getIntent())) {
            webView.loadUrl(APP_URL);
        }
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        handleIncomingIntent(intent);
    }

    private boolean handleIncomingIntent(Intent intent) {
        if (intent == null) return false;
        Uri data = intent.getData();
        if (data != null && "jkpadmin".equalsIgnoreCase(data.getScheme())
                && "auth".equalsIgnoreCase(data.getHost())) {
            String token = data.getQueryParameter("token");
            if (token != null && !token.trim().isEmpty()) {
                offlineView.setVisibility(View.GONE);
                webView.setVisibility(View.VISIBLE);
                String exchangeUrl = BASE_ORIGIN + "/api/auth/app-exchange?token=" + Uri.encode(token.trim());
                webView.loadUrl(exchangeUrl);
                return true;
            }
        }
        return false;
    }

    @SuppressLint("SetJavaScriptEnabled")
    private void configureWebView() {
        CookieManager cookieManager = CookieManager.getInstance();
        cookieManager.setAcceptCookie(true);
        cookieManager.setAcceptThirdPartyCookies(webView, true);

        WebSettings s = webView.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        s.setDatabaseEnabled(true);
        s.setAllowFileAccess(true);
        s.setLoadWithOverviewMode(true);
        s.setUseWideViewPort(true);
        s.setSupportMultipleWindows(false);
        s.setJavaScriptCanOpenWindowsAutomatically(true);
        s.setMediaPlaybackRequiresUserGesture(true);
        s.setCacheMode(WebSettings.LOAD_DEFAULT);

        String ua = s.getUserAgentString();
        if (ua == null || !ua.contains("JKPAdminApp")) {
            s.setUserAgentString((ua != null ? ua : "") + " JKPAdminApp/1.0");
        }

        webView.addJavascriptInterface(new AndroidBridge(), "JKPAndroid");

        webView.setWebViewClient(new WebViewClient() {
            @Override
            public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                Uri uri = request.getUrl();
                if (uri == null) return false;
                String scheme = uri.getScheme() != null ? uri.getScheme().toLowerCase() : "";
                String host = uri.getHost() != null ? uri.getHost().toLowerCase() : "";
                String path = uri.getPath() != null ? uri.getPath() : "";

                if ("jkpadmin".equals(scheme)) {
                    handleIncomingIntent(new Intent(Intent.ACTION_VIEW, uri));
                    return true;
                }

                if ("tel".equals(scheme) || "mailto".equals(scheme) || "sms".equals(scheme)
                        || "geo".equals(scheme) || "whatsapp".equals(scheme)
                        || "otpauth".equals(scheme)) {
                    openExternal(uri);
                    return true;
                }

                // Always route Google OAuth through system Chrome (RFC 8252) so Google allows sign-in
                if (isOwnHost(host) && path.startsWith("/api/auth/google") && !path.contains("callback")) {
                    startExternalGoogleSignIn();
                    return true;
                }

                // Open PDFs or external domains (WhatsApp, Google Maps, GitHub releases, etc.) outside WebView
                if (host.contains("wa.me") || host.contains("whatsapp.com")
                        || host.contains("maps.google.") || host.contains("github.com")
                        || path.endsWith(".apk")) {
                    openExternal(uri);
                    return true;
                }

                if (("http".equals(scheme) || "https".equals(scheme)) && !isOwnHost(host)) {
                    openExternal(uri);
                    return true;
                }

                return false;
            }

            @Override
            public void onPageFinished(WebView view, String url) {
                super.onPageFinished(view, url);
                CookieManager.getInstance().flush();
            }

            @Override
            public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
                super.onReceivedError(view, request, error);
                if (request != null && request.isForMainFrame()) {
                    showOffline();
                }
            }
        });

        webView.setWebChromeClient(new WebChromeClient() {
            @Override
            public boolean onShowFileChooser(WebView view, ValueCallback<Uri[]> callback, FileChooserParams params) {
                if (fileCallback != null) {
                    fileCallback.onReceiveValue(null);
                    fileCallback = null;
                }
                fileCallback = callback;
                pendingChooserParams = params;

                if (acceptsImagesOnly(params) && checkSelfPermission(Manifest.permission.CAMERA) != PackageManager.PERMISSION_GRANTED) {
                    pendingCameraAfterPerm = true;
                    requestPermissions(new String[]{Manifest.permission.CAMERA}, REQ_PERM_CAMERA);
                    return true;
                }

                launchFileChooser(params, checkSelfPermission(Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED);
                return true;
            }
        });

        webView.setDownloadListener((url, userAgent, contentDisposition, mimetype, contentLength) -> {
            String fname = guessFileName(url, mimetype);
            downloadPdfInternal(url, fname);
        });
    }

    private boolean acceptsImagesOnly(WebChromeClient.FileChooserParams params) {
        if (params == null || params.getAcceptTypes() == null) return false;
        for (String t : params.getAcceptTypes()) {
            if (t != null && t.toLowerCase().contains("image")) return true;
        }
        return false;
    }

    private void launchFileChooser(WebChromeClient.FileChooserParams params, boolean includeCamera) {
        Intent contentIntent = new Intent(Intent.ACTION_GET_CONTENT);
        contentIntent.addCategory(Intent.CATEGORY_OPENABLE);
        String[] types = (params != null && params.getAcceptTypes() != null && params.getAcceptTypes().length > 0)
                ? params.getAcceptTypes()
                : new String[]{"image/*"};
        String primaryType = (types[0] != null && !types[0].trim().isEmpty()) ? types[0] : "image/*";
        contentIntent.setType(primaryType);
        contentIntent.putExtra(Intent.EXTRA_ALLOW_MULTIPLE, true);

        Intent chooser = Intent.createChooser(contentIntent, "Add Photo");

        pendingCameraUri = null;
        if (includeCamera && acceptsImagesOnly(params)) {
            try {
                File photoFile = new File(JkpFileProvider.getSharedDir(this),
                        "jkp_cam_" + System.currentTimeMillis() + ".jpg");
                pendingCameraUri = JkpFileProvider.uriForFile(photoFile.getName());
                Intent camIntent = new Intent(MediaStore.ACTION_IMAGE_CAPTURE);
                camIntent.putExtra(MediaStore.EXTRA_OUTPUT, pendingCameraUri);
                camIntent.addFlags(Intent.FLAG_GRANT_WRITE_URI_PERMISSION | Intent.FLAG_GRANT_READ_URI_PERMISSION);
                camIntent.setClipData(ClipData.newRawUri("photo", pendingCameraUri));
                chooser.putExtra(Intent.EXTRA_INITIAL_INTENTS, new Intent[]{camIntent});
            } catch (Exception e) {
                pendingCameraUri = null;
            }
        }

        try {
            startActivityForResult(chooser, REQ_FILE_CHOOSER);
        } catch (Exception e) {
            if (fileCallback != null) {
                fileCallback.onReceiveValue(null);
                fileCallback = null;
            }
            toast("Unable to open camera or gallery.");
        }
    }

    private boolean isOwnHost(String host) {
        return ALLOWED_HOST.equals(host) || ("www." + ALLOWED_HOST).equals(host);
    }

    private void startExternalGoogleSignIn() {
        Uri authUri = Uri.parse(BASE_ORIGIN + "/api/auth/google?app=1");
        openExternal(authUri);
    }

    private void openExternal(Uri uri) {
        try {
            Intent intent = new Intent(Intent.ACTION_VIEW, uri);
            intent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
            startActivity(intent);
        } catch (Exception e) {
            toast("No app found to open that link.");
        }
    }

    private void showOffline() {
        mainHandler.post(() -> {
            webView.setVisibility(View.GONE);
            offlineView.setVisibility(View.VISIBLE);
        });
    }

    private LinearLayout buildOfflineView() {
        LinearLayout layout = new LinearLayout(this);
        layout.setOrientation(LinearLayout.VERTICAL);
        layout.setGravity(Gravity.CENTER);
        layout.setBackgroundColor(Color.parseColor("#04321b"));
        int pad = dp(28);
        layout.setPadding(pad, pad, pad, pad);

        TextView title = new TextView(this);
        title.setText("John Kildunne Plastering");
        title.setTextColor(Color.WHITE);
        title.setTextSize(TypedValue.COMPLEX_UNIT_SP, 22);
        title.setTypeface(null, Typeface.BOLD);
        title.setGravity(Gravity.CENTER);
        layout.addView(title);

        TextView msg = new TextView(this);
        msg.setText("No internet connection right now.\nCheck your signal or Wi-Fi and tap Retry.");
        msg.setTextColor(Color.parseColor("#e4dccd"));
        msg.setTextSize(TypedValue.COMPLEX_UNIT_SP, 15);
        msg.setGravity(Gravity.CENTER);
        LinearLayout.LayoutParams mp = new LinearLayout.LayoutParams(
                ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        mp.topMargin = dp(12);
        mp.bottomMargin = dp(22);
        layout.addView(msg, mp);

        Button retry = new Button(this);
        retry.setText("Retry");
        retry.setBackgroundColor(Color.parseColor("#d69a20"));
        retry.setTextColor(Color.parseColor("#022312"));
        retry.setTypeface(null, Typeface.BOLD);
        retry.setPadding(dp(28), dp(12), dp(28), dp(12));
        retry.setOnClickListener(v -> {
            offlineView.setVisibility(View.GONE);
            webView.setVisibility(View.VISIBLE);
            webView.loadUrl(APP_URL);
        });
        layout.addView(retry);
        return layout;
    }

    private int dp(int v) {
        return (int) TypedValue.applyDimension(
                TypedValue.COMPLEX_UNIT_DIP, v, getResources().getDisplayMetrics());
    }

    private void toast(String message) {
        mainHandler.post(() -> Toast.makeText(this, message, Toast.LENGTH_LONG).show());
    }

    private String resolveAbsoluteUrl(String url) {
        if (url == null) return "";
        String trimmed = url.trim();
        if (trimmed.startsWith("http://") || trimmed.startsWith("https://")) return trimmed;
        if (trimmed.startsWith("/")) return BASE_ORIGIN + trimmed;
        return BASE_ORIGIN + "/" + trimmed;
    }

    private String sanitizeFilename(String name, String fallback) {
        String s = (name == null || name.trim().isEmpty()) ? fallback : name.trim();
        s = s.replaceAll("[^a-zA-Z0-9._-]", "_");
        if (s.isEmpty() || s.startsWith(".")) s = fallback;
        return s;
    }

    private String guessFileName(String url, String mimetype) {
        try {
            Uri u = Uri.parse(url);
            String num = u.getQueryParameter("number");
            if (num != null && !num.isEmpty()) {
                return sanitizeFilename(num + ".pdf", "Document.pdf");
            }
            String last = u.getLastPathSegment();
            if (last != null && last.contains(".")) {
                return sanitizeFilename(last, "Document.pdf");
            }
        } catch (Exception ignored) {}
        return (mimetype != null && mimetype.contains("pdf")) ? "Document.pdf" : "download.bin";
    }

    private void downloadPdfInternal(String rawUrl, String filename) {
        String url = resolveAbsoluteUrl(rawUrl);
        String safeName = sanitizeFilename(filename, "Document.pdf");
        if (!safeName.toLowerCase().endsWith(".pdf")) safeName += ".pdf";

        try {
            DownloadManager.Request req = new DownloadManager.Request(Uri.parse(url));
            String cookies = CookieManager.getInstance().getCookie(url);
            if (cookies != null) req.addRequestHeader("Cookie", cookies);
            req.setTitle(safeName);
            req.setDescription("John Kildunne Plastering");
            req.setMimeType("application/pdf");
            req.setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED);
            req.setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, safeName);
            DownloadManager dm = (DownloadManager) getSystemService(Context.DOWNLOAD_SERVICE);
            if (dm != null) {
                dm.enqueue(req);
                toast("Downloading " + safeName + " to Downloads...");
                return;
            }
        } catch (Exception ignored) {
            // Fall back to sharing cached PDF
        }
        sharePdfInternal(rawUrl, safeName, "", "");
    }

    private void sharePdfInternal(String rawUrl, String filename, String message, String phone) {
        String fullUrl = resolveAbsoluteUrl(rawUrl);
        String safeName = sanitizeFilename(filename, "Document.pdf");
        if (!safeName.toLowerCase().endsWith(".pdf")) safeName += ".pdf";
        final String pdfName = safeName;
        String cookies = CookieManager.getInstance().getCookie(fullUrl);

        new Thread(() -> {
            HttpURLConnection conn = null;
            try {
                URL u = new URL(fullUrl);
                conn = (HttpURLConnection) u.openConnection();
                conn.setInstanceFollowRedirects(true);
                conn.setConnectTimeout(15000);
                conn.setReadTimeout(20000);
                if (cookies != null && !cookies.isEmpty()) {
                    conn.setRequestProperty("Cookie", cookies);
                }
                int code = conn.getResponseCode();
                if (code < 200 || code >= 300) {
                    toast("Could not download PDF (HTTP " + code + ").");
                    return;
                }
                File outFile = new File(JkpFileProvider.getSharedDir(this), pdfName);
                try (InputStream in = new BufferedInputStream(conn.getInputStream());
                     FileOutputStream out = new FileOutputStream(outFile)) {
                    byte[] buf = new byte[8192];
                    int n;
                    while ((n = in.read(buf)) != -1) {
                        out.write(buf, 0, n);
                    }
                }
                Uri contentUri = JkpFileProvider.uriForFile(pdfName);
                mainHandler.post(() -> {
                    Intent share = new Intent(Intent.ACTION_SEND);
                    share.setType("application/pdf");
                    share.putExtra(Intent.EXTRA_STREAM, contentUri);
                    if (message != null && !message.isEmpty()) {
                        share.putExtra(Intent.EXTRA_TEXT, message);
                    }
                    share.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
                    share.setClipData(ClipData.newRawUri(pdfName, contentUri));
                    try {
                        startActivity(Intent.createChooser(share, "Share " + pdfName));
                    } catch (Exception e) {
                        toast("No app available to share PDF.");
                    }
                });
            } catch (Exception e) {
                toast("PDF share failed: " + e.getMessage());
            } finally {
                if (conn != null) conn.disconnect();
            }
        }).start();
    }

    private void startContactPicker() {
        if (checkSelfPermission(Manifest.permission.READ_CONTACTS) != PackageManager.PERMISSION_GRANTED) {
            requestPermissions(new String[]{Manifest.permission.READ_CONTACTS}, REQ_PERM_CONTACTS);
            return;
        }
        try {
            Intent pick = new Intent(Intent.ACTION_PICK, ContactsContract.Contacts.CONTENT_URI);
            startActivityForResult(pick, REQ_PICK_CONTACT);
        } catch (Exception e) {
            sendContactCallbackError("Unable to open phone contacts.");
        }
    }

    private void readPickedContact(Uri contactUri) {
        try {
            ContentResolver cr = getContentResolver();
            String contactId = null;
            String name = "";
            String phone = "";
            String email = "";
            String address = "";
            String postcode = "";

            try (Cursor c = cr.query(contactUri,
                    new String[]{ContactsContract.Contacts._ID, ContactsContract.Contacts.DISPLAY_NAME},
                    null, null, null)) {
                if (c != null && c.moveToFirst()) {
                    contactId = c.getString(0);
                    name = c.getString(1) != null ? c.getString(1) : "";
                }
            }

            if (contactId != null) {
                try (Cursor pc = cr.query(
                        ContactsContract.CommonDataKinds.Phone.CONTENT_URI,
                        new String[]{ContactsContract.CommonDataKinds.Phone.NUMBER},
                        ContactsContract.CommonDataKinds.Phone.CONTACT_ID + " = ?",
                        new String[]{contactId}, null)) {
                    if (pc != null && pc.moveToFirst() && pc.getString(0) != null) {
                        phone = pc.getString(0).trim();
                    }
                }

                try (Cursor ec = cr.query(
                        ContactsContract.CommonDataKinds.Email.CONTENT_URI,
                        new String[]{ContactsContract.CommonDataKinds.Email.ADDRESS},
                        ContactsContract.CommonDataKinds.Email.CONTACT_ID + " = ?",
                        new String[]{contactId}, null)) {
                    if (ec != null && ec.moveToFirst() && ec.getString(0) != null) {
                        email = ec.getString(0).trim();
                    }
                }

                try (Cursor ac = cr.query(
                        ContactsContract.CommonDataKinds.StructuredPostal.CONTENT_URI,
                        new String[]{
                                ContactsContract.CommonDataKinds.StructuredPostal.STREET,
                                ContactsContract.CommonDataKinds.StructuredPostal.CITY,
                                ContactsContract.CommonDataKinds.StructuredPostal.POSTCODE,
                                ContactsContract.CommonDataKinds.StructuredPostal.FORMATTED_ADDRESS
                        },
                        ContactsContract.CommonDataKinds.StructuredPostal.CONTACT_ID + " = ?",
                        new String[]{contactId}, null)) {
                    if (ac != null && ac.moveToFirst()) {
                        String street = ac.getString(0) != null ? ac.getString(0).trim() : "";
                        String city = ac.getString(1) != null ? ac.getString(1).trim() : "";
                        String post = ac.getString(2) != null ? ac.getString(2).trim() : "";
                        String formatted = ac.getString(3) != null ? ac.getString(3).trim() : "";
                        List<String> parts = new ArrayList<>();
                        if (!street.isEmpty()) parts.add(street.replace("\n", ", "));
                        if (!city.isEmpty()) parts.add(city);
                        address = parts.isEmpty() ? formatted.replace("\n", ", ") : String.join(", ", parts);
                        postcode = post;
                        if (postcode.isEmpty() && !address.isEmpty()) {
                            Matcher m = UK_POSTCODE_RE.matcher(address);
                            if (m.find()) {
                                postcode = m.group(1).toUpperCase();
                            }
                        }
                    }
                }
            }

            JSONObject obj = new JSONObject();
            obj.put("name", name);
            obj.put("phone", phone);
            obj.put("email", email);
            obj.put("address", address);
            obj.put("postcode", postcode);
            String js = "window.__onAndroidContactPicked && window.__onAndroidContactPicked(" + obj.toString() + ");";
            mainHandler.post(() -> webView.evaluateJavascript(js, null));
        } catch (Exception e) {
            sendContactCallbackError("Could not read that contact.");
        }
    }

    private void sendContactCallbackError(String msg) {
        try {
            JSONObject obj = new JSONObject();
            obj.put("error", msg);
            String js = "window.__onAndroidContactPicked && window.__onAndroidContactPicked(" + obj.toString() + ");";
            mainHandler.post(() -> webView.evaluateJavascript(js, null));
        } catch (Exception ignored) {}
    }

    @Override
    public void onRequestPermissionsResult(int requestCode, String[] permissions, int[] grantResults) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults);
        boolean granted = grantResults != null && grantResults.length > 0
                && grantResults[0] == PackageManager.PERMISSION_GRANTED;

        if (requestCode == REQ_PERM_CONTACTS) {
            if (granted) {
                startContactPicker();
            } else {
                sendContactCallbackError("Contacts permission denied. Enable it in Phone Settings to import customers.");
            }
        } else if (requestCode == REQ_PERM_CAMERA && pendingCameraAfterPerm) {
            pendingCameraAfterPerm = false;
            WebChromeClient.FileChooserParams params = pendingChooserParams;
            pendingChooserParams = null;
            launchFileChooser(params, granted);
        }
    }

    @Override
    protected void onActivityResult(int requestCode, int resultCode, Intent data) {
        super.onActivityResult(requestCode, resultCode, data);

        if (requestCode == REQ_PICK_CONTACT) {
            if (resultCode == RESULT_OK && data != null && data.getData() != null) {
                readPickedContact(data.getData());
            }
            return;
        }

        if (requestCode == REQ_FILE_CHOOSER && fileCallback != null) {
            Uri[] results = null;
            if (resultCode == RESULT_OK) {
                if (data != null && data.getClipData() != null) {
                    int count = data.getClipData().getItemCount();
                    results = new Uri[count];
                    for (int i = 0; i < count; i++) {
                        results[i] = data.getClipData().getItemAt(i).getUri();
                    }
                } else if (data != null && data.getData() != null) {
                    results = new Uri[]{data.getData()};
                } else if (pendingCameraUri != null) {
                    results = new Uri[]{pendingCameraUri};
                }
            }
            fileCallback.onReceiveValue(results);
            fileCallback = null;
            pendingCameraUri = null;
        }
    }

    @Override
    public void onBackPressed() {
        if (webView != null && webView.getVisibility() == View.VISIBLE) {
            webView.evaluateJavascript(
                    "window.__jkpHandleBack ? window.__jkpHandleBack() : false",
                    value -> {
                        if ("true".equals(value)) return;
                        if (webView.canGoBack()) webView.goBack();
                        else finish();
                    });
        } else {
            super.onBackPressed();
        }
    }

    @Override
    protected void onPause() {
        super.onPause();
        CookieManager.getInstance().flush();
    }

    private void shareCsvInternal(String filename, String csvContent) {
        String safeName = sanitizeFilename(filename, "report.csv");
        if (!safeName.toLowerCase().endsWith(".csv")) safeName += ".csv";
        final String csvName = safeName;
        final String body = csvContent != null ? csvContent : "";
        new Thread(() -> {
            try {
                File outFile = new File(JkpFileProvider.getSharedDir(this), csvName);
                try (FileOutputStream out = new FileOutputStream(outFile)) {
                    out.write(body.getBytes(StandardCharsets.UTF_8));
                }
                Uri contentUri = JkpFileProvider.uriForFile(csvName);
                mainHandler.post(() -> {
                    Intent share = new Intent(Intent.ACTION_SEND);
                    share.setType("text/csv");
                    share.putExtra(Intent.EXTRA_STREAM, contentUri);
                    share.addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
                    share.setClipData(ClipData.newRawUri(csvName, contentUri));
                    try {
                        startActivity(Intent.createChooser(share, "Save or share " + csvName));
                    } catch (Exception e) {
                        toast("No app available to open CSV.");
                    }
                });
            } catch (Exception e) {
                toast("CSV export failed: " + e.getMessage());
            }
        }).start();
    }

    public class AndroidBridge {
        @JavascriptInterface
        public String getAppVersion() {
            return "1.2.0";
        }

        @JavascriptInterface
        public void startGoogleSignIn() {
            mainHandler.post(MainActivity.this::startExternalGoogleSignIn);
        }

        @JavascriptInterface
        public void pickPhoneContact() {
            mainHandler.post(MainActivity.this::startContactPicker);
        }

        @JavascriptInterface
        public void sharePdf(String pdfUrl, String filename, String message, String phone) {
            sharePdfInternal(pdfUrl, filename, message, phone);
        }

        @JavascriptInterface
        public void downloadPdf(String pdfUrl, String filename) {
            mainHandler.post(() -> downloadPdfInternal(pdfUrl, filename));
        }

        @JavascriptInterface
        public void downloadCsv(String filename, String csvContent) {
            shareCsvInternal(filename, csvContent);
        }

        @JavascriptInterface
        public void print() {
            mainHandler.post(() -> {
                PrintManager pm = (PrintManager) getSystemService(Context.PRINT_SERVICE);
                if (pm == null || webView == null) return;
                PrintDocumentAdapter adapter = webView.createPrintDocumentAdapter("JohnKildunneDocument");
                pm.print("John Kildunne Document", adapter, new PrintAttributes.Builder().build());
            });
        }
    }
}
