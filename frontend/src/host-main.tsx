import React from "react";
import ReactDOM from "react-dom/client";
import App from "../../vendor/menumania/free-core/frontend/src/App";
import GuestMenu from "../../vendor/menumania/free-core/frontend/src/guest-menu/GuestMenu";
import { merchantAdapter } from "./host-adapter";
import "../../vendor/menumania/free-core/frontend/src/styles.css";
import "../node_modules/glisse/dist/styles.css";
import "./host.css";

const basePath = document.querySelector<HTMLMetaElement>('meta[name="menumania-base-path"]')?.content ?? "";
const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="menumania-csrf-token"]')?.content ?? "";
const isGuestMenu = window.location.pathname === basePath + "/menu"
  || window.location.pathname === basePath + "/menu/";

function HostApplication() {
  const [uploading, setUploading] = React.useState(false);
  const [mediaReference, setMediaReference] = React.useState("");
  const [uploadError, setUploadError] = React.useState("");
  const [backups, setBackups] = React.useState<Array<{ backupId: string; createdAt?: string; status: "valid" | "invalid" }>>([]);
  const [backupLoading, setBackupLoading] = React.useState(false);
  const [backupBusy, setBackupBusy] = React.useState(false);
  const [backupMessage, setBackupMessage] = React.useState("");
  const [backupError, setBackupError] = React.useState("");

  async function loadBackups() {
    setBackupLoading(true);
    try {
      const response = await fetch(basePath + "/api/merchant/backups", {
        method: "GET",
        credentials: "same-origin",
        headers: { "Accept": "application/json" }
      });
      if (response.status === 401) {
        window.location.assign(basePath + "/login");
        return;
      }
      if (!response.ok) throw new Error("backup_list_failed");
      const result = await response.json() as { backups?: Array<{ backupId: string; createdAt?: string; status: "valid" | "invalid" }> };
      setBackups(Array.isArray(result.backups) ? result.backups : []);
      setBackupError("");
    } catch {
      setBackupError("فهرست نسخه‌های پشتیبان دریافت نشد.");
    } finally {
      setBackupLoading(false);
    }
  }

  React.useEffect(() => {
    if (!isGuestMenu) void loadBackups();
  }, []);

  async function createBackup() {
    setBackupBusy(true);
    setBackupError("");
    setBackupMessage("");
    try {
      const response = await fetch(basePath + "/api/merchant/backups/create", {
        method: "POST",
        credentials: "same-origin",
        headers: {
          "Content-Type": "application/json",
          "X-CSRF-Token": csrfToken
        },
        body: "{}"
      });
      if (response.status === 401) {
        window.location.assign(basePath + "/login");
        return;
      }
      if (!response.ok) throw new Error("backup_create_failed");
      setBackupMessage("نسخهٔ پشتیبان با موفقیت ساخته شد.");
      await loadBackups();
    } catch {
      setBackupError("ساخت نسخهٔ پشتیبان انجام نشد.");
    } finally {
      setBackupBusy(false);
    }
  }

  async function restoreBackup(backupId: string) {
    if (!window.confirm("بازیابی این نسخه، منوی فعلی را جایگزین می‌کند. ادامه می‌دهید؟")) return;
    setBackupBusy(true);
    setBackupError("");
    setBackupMessage("");
    try {
      const response = await fetch(basePath + "/api/merchant/backups/restore", {
        method: "POST",
        credentials: "same-origin",
        headers: {
          "Content-Type": "application/json",
          "X-CSRF-Token": csrfToken
        },
        body: JSON.stringify({ backupId })
      });
      if (response.status === 401) {
        window.location.assign(basePath + "/login");
        return;
      }
      if (response.status === 409) throw new Error("concurrent_change");
      if (!response.ok) throw new Error("backup_restore_failed");
      window.location.reload();
    } catch (error) {
      setBackupError(error instanceof Error && error.message === "concurrent_change"
        ? "منو هم‌زمان تغییر کرده است؛ صفحه را تازه کنید و دوباره بررسی کنید."
        : "بازیابی انجام نشد؛ ممکن است نسخه خراب یا نامعتبر باشد.");
    } finally {
      setBackupBusy(false);
    }
  }

  if (isGuestMenu) return <GuestMenu source={basePath + "/menu.json"} />;

  async function uploadMedia(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setUploadError("");
    setMediaReference("");

    const formElement = event.currentTarget;
    const formData = new FormData(formElement);
    const file = formData.get("media");
    if (!(file instanceof File) || file.size < 1 || file.size > 5 * 1024 * 1024) {
      setUploadError("فایل باید تصویر معتبر و حداکثر ۵ مگابایت باشد.");
      return;
    }

    setUploading(true);
    try {
      const response = await fetch(basePath + "/api/merchant/media", {
        method: "POST",
        credentials: "same-origin",
        headers: { "X-CSRF-Token": csrfToken },
        body: formData
      });
      if (response.status === 401) {
        window.location.assign(basePath + "/login");
        return;
      }
      if (!response.ok) throw new Error("upload_failed");
      const result = await response.json() as { reference?: string };
      if (!result.reference) throw new Error("missing_reference");
      setMediaReference(result.reference);
      formElement.reset();
    } catch {
      setUploadError("بارگذاری تصویر انجام نشد. نوع فایل و حجم آن را بررسی کنید.");
    } finally {
      setUploading(false);
    }
  }

  return (
    <>
      <App adapter={merchantAdapter} />
      <details className="host-media-upload">
        <summary>بارگذاری تصویر</summary>
        <form onSubmit={uploadMedia} encType="multipart/form-data">
          <label htmlFor="host-media-file">تصویر PNG، JPEG یا WebP (حداکثر ۵ مگابایت)</label>
          <input id="host-media-file" type="file" name="media" accept="image/png,image/jpeg,image/webp" required />
          <button type="submit" disabled={uploading}>{uploading ? "در حال بارگذاری…" : "بارگذاری"}</button>
        </form>
        {uploadError && <p role="alert">{uploadError}</p>}
        {mediaReference && (
          <div className="host-media-result">
            <label htmlFor="host-media-reference">شناسهٔ تصویر</label>
            <input id="host-media-reference" readOnly value={mediaReference} onFocus={(event) => event.currentTarget.select()} />
            <p>شناسه را کپی کنید و در فیلد «شناسهٔ رسانه» آیتم منو قرار دهید.</p>
          </div>
        )}
      </details>
      <details className="host-backups">
        <summary>پشتیبان‌گیری و بازیابی</summary>
        <p>نسخه فقط اطلاعات منو و شناسهٔ تصاویر را نگه می‌دارد؛ فایل تصویر جداگانه است.</p>
        <button type="button" onClick={createBackup} disabled={backupBusy}>
          {backupBusy ? "در حال انجام…" : "ساخت نسخهٔ پشتیبان"}
        </button>
        {backupLoading && <p>در حال دریافت فهرست…</p>}
        {backupMessage && <p role="status">{backupMessage}</p>}
        {backupError && <p role="alert">{backupError}</p>}
        <ul>
          {backups.map((backup) => (
            <li key={backup.backupId}>
              <span>{backup.createdAt ? new Date(backup.createdAt).toLocaleString("fa-IR") : "نسخهٔ نامعتبر"}</span>
              {backup.status === "valid"
                ? <button type="button" onClick={() => restoreBackup(backup.backupId)} disabled={backupBusy}>بازیابی</button>
                : <span>قابل بازیابی نیست</span>}
            </li>
          ))}
        </ul>
        {!backupLoading && backups.length === 0 && <p>هنوز نسخهٔ پشتیبانی ساخته نشده است.</p>}
      </details>
      <form className="host-logout" method="post" action={basePath + "/logout"}>
        <input type="hidden" name="csrf_token" value={csrfToken} />
        <button type="submit">خروج</button>
      </form>
    </>
  );
}

ReactDOM.createRoot(document.getElementById("root")!).render(
  <React.StrictMode><HostApplication /></React.StrictMode>
);
