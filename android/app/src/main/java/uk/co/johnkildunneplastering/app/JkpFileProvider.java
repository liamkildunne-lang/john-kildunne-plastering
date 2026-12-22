package uk.co.johnkildunneplastering.app;

import android.content.ContentProvider;
import android.content.ContentValues;
import android.database.Cursor;
import android.database.MatrixCursor;
import android.net.Uri;
import android.os.ParcelFileDescriptor;
import android.provider.OpenableColumns;

import java.io.File;
import java.io.FileNotFoundException;
import java.io.IOException;

/**
 * Pure platform ContentProvider (zero AndroidX dependency) serving only files
 * inside getContext().getCacheDir()/shared/ for PDF sharing and camera capture.
 */
public class JkpFileProvider extends ContentProvider {

    public static final String AUTHORITY = "uk.co.johnkildunneplastering.app.fileprovider";

    public static File getSharedDir(android.content.Context ctx) {
        File dir = new File(ctx.getCacheDir(), "shared");
        if (!dir.exists()) {
            dir.mkdirs();
        }
        return dir;
    }

    public static Uri uriForFile(String filename) {
        return new Uri.Builder()
                .scheme("content")
                .authority(AUTHORITY)
                .appendPath(filename)
                .build();
    }

    private File resolveSafeFile(Uri uri) throws FileNotFoundException {
        if (getContext() == null || uri == null) {
            throw new FileNotFoundException("Invalid context or URI");
        }
        String segment = uri.getLastPathSegment();
        if (segment == null || segment.trim().isEmpty()
                || segment.contains("..") || segment.contains("/") || segment.contains("\\")) {
            throw new FileNotFoundException("Forbidden path segment");
        }
        File sharedDir = getSharedDir(getContext());
        File target = new File(sharedDir, segment);
        try {
            String baseCanonical = sharedDir.getCanonicalPath() + File.separator;
            String targetCanonical = target.getCanonicalPath();
            if (!targetCanonical.startsWith(baseCanonical)) {
                throw new FileNotFoundException("Path escapes shared directory");
            }
        } catch (IOException e) {
            throw new FileNotFoundException("Failed to resolve canonical path");
        }
        return target;
    }

    @Override
    public boolean onCreate() {
        return true;
    }

    @Override
    public Cursor query(Uri uri, String[] projection, String selection, String[] selectionArgs, String sortOrder) {
        File file;
        try {
            file = resolveSafeFile(uri);
        } catch (FileNotFoundException e) {
            return null;
        }
        if (projection == null || projection.length == 0) {
            projection = new String[]{OpenableColumns.DISPLAY_NAME, OpenableColumns.SIZE};
        }
        String[] cols = new String[projection.length];
        Object[] vals = new Object[projection.length];
        int idx = 0;
        for (String col : projection) {
            if (OpenableColumns.DISPLAY_NAME.equals(col)) {
                cols[idx] = OpenableColumns.DISPLAY_NAME;
                vals[idx] = file.getName();
                idx++;
            } else if (OpenableColumns.SIZE.equals(col)) {
                cols[idx] = OpenableColumns.SIZE;
                vals[idx] = file.length();
                idx++;
            }
        }
        String[] outCols = new String[idx];
        Object[] outVals = new Object[idx];
        System.arraycopy(cols, 0, outCols, 0, idx);
        System.arraycopy(vals, 0, outVals, 0, idx);
        MatrixCursor cursor = new MatrixCursor(outCols, 1);
        cursor.addRow(outVals);
        return cursor;
    }

    @Override
    public String getType(Uri uri) {
        String name = uri != null && uri.getLastPathSegment() != null
                ? uri.getLastPathSegment().toLowerCase()
                : "";
        if (name.endsWith(".pdf")) return "application/pdf";
        if (name.endsWith(".csv")) return "text/csv";
        if (name.endsWith(".jpg") || name.endsWith(".jpeg")) return "image/jpeg";
        if (name.endsWith(".png")) return "image/png";
        if (name.endsWith(".webp")) return "image/webp";
        return "application/octet-stream";
    }

    @Override
    public ParcelFileDescriptor openFile(Uri uri, String mode) throws FileNotFoundException {
        File file = resolveSafeFile(uri);
        String safeMode = mode == null ? "r" : mode.toLowerCase();
        int flags;
        if (safeMode.contains("rw") || safeMode.contains("wr")) {
            flags = ParcelFileDescriptor.MODE_READ_WRITE | ParcelFileDescriptor.MODE_CREATE;
        } else if (safeMode.contains("w")) {
            flags = ParcelFileDescriptor.MODE_WRITE_ONLY
                    | ParcelFileDescriptor.MODE_CREATE
                    | ParcelFileDescriptor.MODE_TRUNCATE;
        } else {
            flags = ParcelFileDescriptor.MODE_READ_ONLY;
        }
        return ParcelFileDescriptor.open(file, flags);
    }

    @Override
    public Uri insert(Uri uri, ContentValues values) {
        throw new UnsupportedOperationException("Insert not supported");
    }

    @Override
    public int delete(Uri uri, String selection, String[] selectionArgs) {
        try {
            File file = resolveSafeFile(uri);
            return file.delete() ? 1 : 0;
        } catch (FileNotFoundException e) {
            return 0;
        }
    }

    @Override
    public int update(Uri uri, ContentValues values, String selection, String[] selectionArgs) {
        throw new UnsupportedOperationException("Update not supported");
    }
}
