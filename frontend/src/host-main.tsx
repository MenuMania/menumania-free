import React from "react";
import ReactDOM from "react-dom/client";
import App from "../../vendor/menumania/free-core/frontend/src/App";
import GuestMenu from "../../vendor/menumania/free-core/frontend/src/guest-menu/GuestMenu";
import { merchantAdapter } from "./host-adapter";
import "../../vendor/menumania/free-core/frontend/src/styles.css";
import "glisse/styles.css";
import "./host.css";

const basePath = document.querySelector<HTMLMetaElement>('meta[name="menumania-base-path"]')?.content ?? "";
const isGuestMenu = window.location.pathname === basePath + "/menu"
  || window.location.pathname === basePath + "/menu/";

function HostApplication() {
  if (isGuestMenu) return <GuestMenu source={basePath + "/menu.json"} />;
  return (
    <>
      <App adapter={merchantAdapter} />
      <form className="host-logout" method="post" action={basePath + "/logout"}>
        <input type="hidden" name="csrf_token" value={document.querySelector<HTMLMetaElement>('meta[name="menumania-csrf-token"]')?.content ?? ""} />
        <button type="submit">خروج</button>
      </form>
    </>
  );
}

ReactDOM.createRoot(document.getElementById("root")!).render(
  <React.StrictMode><HostApplication /></React.StrictMode>
);
