#!/usr/bin/env python3
"""
Mechavision Dental — ONE standalone Telegram bot (Python) for all clinics.

Multi-tenant: there is a single bot, but every clinic/user has its own
connection. A clinic generates a one-time link code in the website
Settings and sends /start MV-XXXXXX to this bot; from then on that chat
sees ONLY its own clinic's data and approvals. Nobody sees anyone else's.

Why an API? InfinityFree does not allow an external SQL host, so this bot
never connects to MySQL. It pulls everything through api-bot.php using
the embed config (API_URL + BOT_SECRET) copied from Settings into .env.
The bot token and secret live only with whoever runs the bot; clinic
users only ever see their own link code.

Run:  python bot.py
Only dependency: requests. Config comes from .env (see .env.example).
"""
from __future__ import annotations

import html
import logging
import os
import sys
import time
from dataclasses import dataclass
from pathlib import Path

import requests

BASE_DIR = Path(__file__).resolve().parent
log = logging.getLogger("mechavision-dental-bot")


# ---------------------------------------------------------------- config
@dataclass
class Config:
    api_url: str
    bot_secret: str
    bot_token: str
    poll_seconds: int = 5

    @classmethod
    def load(cls, env_path: Path | None = None) -> "Config":
        values: dict[str, str] = {}
        path = env_path or (BASE_DIR / ".env")
        if path.exists():
            for line in path.read_text(encoding="utf-8").splitlines():
                line = line.strip()
                if not line or line.startswith("#") or "=" not in line:
                    continue
                key, _, value = line.partition("=")
                values[key.strip()] = value.strip().strip('"').strip("'")
        # Real environment variables win over the .env file.
        for key in ("API_URL", "BOT_SECRET", "API_KEY", "BOT_TOKEN", "POLL_SECONDS"):
            if os.environ.get(key):
                values[key] = os.environ[key].strip()

        if not values.get("BOT_SECRET") and values.get("API_KEY"):
            values["BOT_SECRET"] = values["API_KEY"]  # older embed snippets
        missing = [k for k in ("API_URL", "BOT_SECRET", "BOT_TOKEN")
                   if not values.get(k) or values[k].startswith(("PASTE_", "PRESS_"))]
        if missing:
            raise SystemExit(
                "کۆنفیگەکە تەواو نییە / Missing config: " + ", ".join(missing)
                + "\nCopy the embed config from the website Settings page "
                  "(Telegram Bot (Python)) into .env and paste BOT_TOKEN + CHAT_ID."
            )
        try:
            poll = max(2, int(values.get("POLL_SECONDS", "5")))
        except ValueError:
            poll = 5
        return cls(
            api_url=values["API_URL"].rstrip("?"),
            bot_secret=values["BOT_SECRET"],
            bot_token=values["BOT_TOKEN"],
            poll_seconds=poll,
        )


# ---------------------------------------------------------------- API client
class ApiError(Exception):
    pass


class ApiClient:
    """Talks to api-bot.php. Retries with backoff; raises ApiError if down."""

    def __init__(self, cfg: Config, session: requests.Session | None = None):
        self.cfg = cfg
        self.session = session or requests.Session()

    def call(self, action: str, _retries: int = 3, **params) -> dict:
        params = {"action": action, **params}
        delay = 1.0
        last_exc: Exception | None = None
        for attempt in range(_retries):
            try:
                resp = self.session.post(
                    self.cfg.api_url,
                    json=params,
                    headers={"X-Bot-Secret": self.cfg.bot_secret},
                    timeout=20,
                )
                if resp.status_code == 401:
                    raise ApiError("bot secret rejected (401) — regenerate it in Settings "
                                   "and paste the new secret into .env")
                if resp.status_code == 503:
                    raise ApiError("API not configured on the website yet — "
                                   "press Generate key in Settings")
                try:
                    data = resp.json()
                except ValueError:
                    data = {}
                if not data.get("ok"):
                    # Surface the API error code (e.g. chat_not_linked,
                    # clinic_mismatch) so callers can react precisely.
                    raise ApiError(f"API error: {data.get('error', resp.status_code)}")
                resp.raise_for_status()
                return data
            except ApiError:
                raise
            except Exception as exc:  # network, timeout, bad JSON, 5xx...
                last_exc = exc
                if attempt < _retries - 1:
                    time.sleep(delay)
                    delay *= 2
        raise ApiError(f"website API unreachable: {last_exc}")

    def ping(self) -> dict:
        return self.call("ping")

    def pending_notifications(self, limit: int = 20) -> list[dict]:
        return self.call("pending_notifications", limit=limit).get("notifications", [])

    def mark_sent(self, ids: list[int]) -> dict:
        return self.call("mark_sent", ids=ids)

    def mark_failed(self, ids: list[int]) -> dict:
        return self.call("mark_failed", ids=ids)

    def link_chat(self, code: str, chat_id: str, username: str = "") -> dict:
        return self.call("link_chat", code=code, chat_id=chat_id,
                         telegram_username=username)

    def unlink_chat(self, chat_id: str) -> dict:
        return self.call("unlink_chat", chat_id=chat_id)

    def chat_clinic(self, chat_id: str) -> dict:
        return self.call("chat_clinic", chat_id=chat_id)

    def pending_approvals(self, chat_id: str) -> list[dict]:
        return self.call("pending_approvals", chat_id=chat_id).get("appointments", [])

    def approve(self, appointment_id: int, chat_id: str) -> dict:
        return self.call("approve_appointment", appointment_id=appointment_id,
                         chat_id=chat_id, notify=0)

    def reject(self, appointment_id: int, chat_id: str) -> dict:
        return self.call("reject_appointment", appointment_id=appointment_id,
                         chat_id=chat_id, notify=0)

    def today(self, chat_id: str) -> dict:
        return self.call("today_appointments", chat_id=chat_id)

    def stats(self, chat_id: str) -> dict:
        return self.call("stats", chat_id=chat_id)

    def reminders(self, chat_id: str) -> dict:
        return self.call("tomorrow_reminders", chat_id=chat_id)


# ---------------------------------------------------------------- Telegram
class TelegramClient:
    def __init__(self, token: str, session: requests.Session | None = None):
        self.base = f"https://api.telegram.org/bot{token}"
        self.session = session or requests.Session()

    def _call(self, method: str, payload: dict, timeout: int = 20) -> dict:
        resp = self.session.post(f"{self.base}/{method}", json=payload, timeout=timeout)
        data = resp.json()
        if not data.get("ok"):
            raise ApiError(f"Telegram {method} failed: {data.get('description', resp.status_code)}")
        return data.get("result", {})

    def send_message(self, chat_id: str, text: str, buttons: list | None = None) -> dict:
        payload: dict = {"chat_id": chat_id, "text": text, "parse_mode": "HTML",
                         "disable_web_page_preview": True}
        if buttons:
            payload["reply_markup"] = {"inline_keyboard": buttons}
        return self._call("sendMessage", payload)

    def edit_message(self, chat_id: str, message_id: int, text: str) -> dict:
        return self._call("editMessageText", {
            "chat_id": chat_id, "message_id": message_id, "text": text,
            "parse_mode": "HTML", "disable_web_page_preview": True,
        })

    def answer_callback(self, callback_id: str, text: str) -> None:
        try:
            self._call("answerCallbackQuery", {"callback_query_id": callback_id, "text": text})
        except Exception:
            pass

    def get_updates(self, offset: int, timeout: int = 10) -> list[dict]:
        return self._call("getUpdates", {
            "offset": offset, "timeout": timeout,
            "allowed_updates": ["message", "callback_query"],
        }, timeout=timeout + 10)


def approval_buttons(appointment_id: int) -> list:
    return [[
        {"text": "✅ پەسەند بکە", "callback_data": f"approve:{appointment_id}"},
        {"text": "❌ ڕەتی بکەرەوە", "callback_data": f"reject:{appointment_id}"},
    ]]


# ---------------------------------------------------------------- formatting (Kurdish)
def fmt_appointment(a: dict) -> str:
    icon = {"pending": "⏳", "approved": "✅", "rejected": "❌",
            "completed": "✔️", "cancelled": "🚫"}.get(a.get("status", ""), "🦷")
    lines = [
        f"{icon} <b>{html.escape(str(a.get('patient_name', '')))}</b>",
        f"📅 {a.get('appt_date', '')} ⏰ {str(a.get('appt_time', ''))[:5]}",
    ]
    if a.get("doctor_name"):
        lines.append(f"🦷 {html.escape(str(a['doctor_name']))}")
    if a.get("service_name"):
        lines.append(f"✨ {html.escape(str(a['service_name']))}")
    if a.get("patient_phone"):
        lines.append(f"📞 {html.escape(str(a['patient_phone']))}")
    return "\n".join(lines)


HELP_TEXT = (
    "🦷 <b>Mechavision Dental — بۆتی کلینیک</b>\n\n"
    "/today — نۆرەکانی ئەمڕۆ\n"
    "/pending — نۆرە چاوەڕوانەکانی پەسەندکردن\n"
    "/stats — ئاماری ئەمڕۆ\n"
    "/reminders — یادخستنەوەکانی سبەینێ\n"
    "/unlink — بڕینی بەستنەوەی کلینیکەکەت\n"
    "/start — ئەم یارمەتییە"
)

LINK_TEXT = (
    "🔗 <b>سەرەتا کلینیکەکەت ببەستەرەوە</b>\n\n"
    "لە وێبەکەدا بچۆ <b>ڕێکخستنەکان ← بۆتی تیلیگرام (Python)</b>، "
    "کۆدی بەستنەوە دروست بکە و لێرە بینێرە:\n"
    "<code>/start MV-XXXXXX</code>\n\n"
    "دوای بەستنەوە تەنها داتای کلینیکەکەی خۆت دەبینیت."
)


# ---------------------------------------------------------------- bot core
class DentalBot:
    def __init__(self, cfg: Config, api: ApiClient, tg: TelegramClient):
        self.cfg = cfg
        self.api = api
        self.tg = tg
        self.offset = 0
        self._last_poll = 0.0
        self._last_ping = 0.0

    # -- outgoing notifications -------------------------------------------
    def poll_notifications(self) -> int:
        sent_ids: list[int] = []
        failed_ids: list[int] = []
        for note in self.api.pending_notifications():
            buttons = approval_buttons(note["appointment_id"]) if note.get("needs_approval") else None
            chat_ids = note.get("chat_ids") or []
            delivered = 0
            for chat_id in chat_ids:
                try:
                    self.tg.send_message(str(chat_id), note["message"], buttons)
                    delivered += 1
                except Exception as exc:
                    log.warning("send to chat %s failed for notification %s: %s",
                                chat_id, note.get("id"), exc)
            if delivered:
                sent_ids.append(int(note["id"]))
            elif chat_ids:
                failed_ids.append(int(note["id"]))
        if sent_ids:
            self.api.mark_sent(sent_ids)
        if failed_ids:
            try:
                self.api.mark_failed(failed_ids)
            except Exception as exc:
                log.warning("mark_failed failed: %s", exc)
        return len(sent_ids)

    # -- commands ----------------------------------------------------------
    def handle_command(self, chat_id: str, text: str, username: str = "") -> None:
        parts = text.strip().split()
        cmd = parts[0].split("@")[0].lower() if parts else ""
        if cmd == "/start" and len(parts) > 1:
            # /start MV-XXXXXX — bind this chat to that clinic (one-time code).
            try:
                result = self.api.link_chat(parts[1].strip().upper(), chat_id, username)
            except ApiError as exc:
                log.warning("link failed for chat %s: %s", chat_id, exc)
                self.tg.send_message(chat_id,
                    "❌ کۆدەکە هەڵەیە یان بەسەرچووە. لە ڕێکخستنەکان کۆدێکی نوێ دروست بکە.")
                return
            self.tg.send_message(chat_id,
                f"✅ بەسترایەوە بە کلینیکی <b>{html.escape(str(result.get('clinic_name', '')))}</b>\n"
                "ئێستا تەنها داتای کلینیکەکەی خۆت دەبینیت.\n\n" + HELP_TEXT)
            return
        if cmd == "/unlink":
            self.api.unlink_chat(chat_id)
            self.tg.send_message(chat_id, "🔓 بەستنەوەکە بڕدرا. بۆ بەستنەوەی دووبارە کۆدێکی نوێ لە ڕێکخستنەکان دروست بکە.")
            return
        if cmd in ("/start", "/help"):
            info = self.api.chat_clinic(chat_id)
            if info.get("linked"):
                self.tg.send_message(chat_id,
                    f"🦷 کلینیک: <b>{html.escape(str(info.get('clinic_name', '')))}</b>\n\n" + HELP_TEXT)
            else:
                self.tg.send_message(chat_id, LINK_TEXT)
            return
        # Every data command is scoped server-side to this chat's clinic.
        try:
            if cmd == "/today":
                data = self.api.today(chat_id)
                rows = data.get("appointments", [])
                body = "\n\n".join(fmt_appointment(a) for a in rows) or "ئەمڕۆ هیچ نۆرەیەک نییە. 🎉"
                self.tg.send_message(chat_id, f"📅 <b>نۆرەکانی ئەمڕۆ — {data.get('date', '')}</b>\n\n{body}")
            elif cmd == "/pending":
                rows = self.api.pending_approvals(chat_id)
                if not rows:
                    self.tg.send_message(chat_id, "✅ هیچ نۆرەیەکی چاوەڕوان نییە.")
                for a in rows:
                    self.tg.send_message(chat_id, "⏳ <b>نۆرەی چاوەڕوان</b>\n" + fmt_appointment(a),
                                         approval_buttons(int(a["id"])))
            elif cmd == "/stats":
                st = self.api.stats(chat_id)
                self.tg.send_message(chat_id,
                    f"📊 <b>ئاماری ئەمڕۆ — {st.get('date', '')}</b>\n"
                    f"🦷 {html.escape(str(st.get('clinic_name', '')))}\n"
                    f"💰 قازانجی ئەمڕۆ: {float(st.get('today_revenue', 0)):,.0f} {st.get('currency', 'IQD')}\n"
                    f"📅 نۆرەکانی ئەمڕۆ: {st.get('today_appointments', 0)}\n"
                    f"⏳ چاوەڕوانی پەسەندکردن: {st.get('pending_approvals', 0)}\n"
                    f"🧑 نەخۆشی نوێ: {st.get('new_patients_today', 0)}")
            elif cmd == "/reminders":
                data = self.api.reminders(chat_id)
                rows = data.get("reminders", [])
                if not rows:
                    self.tg.send_message(chat_id, "🔔 سبەینێ هیچ نۆرەیەکی پەسەندکراو نییە.")
                    return
                lines = [f"🔔 <b>یادخستنەوەکانی سبەینێ — {data.get('date', '')}</b>"]
                for a in rows:
                    lines.append(fmt_appointment(a) + f"\n💬 <a href=\"{a.get('whatsapp_link', '')}\">واتساپ</a>")
                self.tg.send_message(chat_id, "\n\n".join(lines))
        except ApiError as exc:
            if "chat_not_linked" in str(exc):
                self.tg.send_message(chat_id, LINK_TEXT)
            else:
                raise
        # Unknown text is ignored quietly.

    def handle_callback(self, cb: dict) -> None:
        data = str(cb.get("data", ""))
        message = cb.get("message") or {}
        chat_id = str((message.get("chat") or {}).get("id", ""))
        message_id = message.get("message_id")
        if ":" not in data:
            return
        action, _, raw_id = data.partition(":")
        if action not in ("approve", "reject") or not raw_id.isdigit():
            return
        appointment_id = int(raw_id)
        try:
            result = (self.api.approve(appointment_id, chat_id) if action == "approve"
                      else self.api.reject(appointment_id, chat_id))
        except Exception as exc:
            log.warning("callback %s failed: %s", data, exc)
            self.tg.answer_callback(cb["id"], "هەڵە ڕوویدا، دووبارە هەوڵ بدەرەوە")
            return
        status = result.get("status", "")
        label = "✅ پەسەند کرا" if status == "approved" else "❌ ڕەت کرایەوە"
        if not result.get("changed"):
            label += " (پێشتر بڕیار دراوە)"
        self.tg.answer_callback(cb["id"], label)
        if chat_id and message_id:
            appt = result.get("appointment") or {}
            try:
                self.tg.edit_message(chat_id, int(message_id),
                                     f"{label}\n" + (fmt_appointment(appt) if appt else ""))
            except Exception as exc:
                log.warning("edit_message failed: %s", exc)

    def handle_update(self, update: dict) -> None:
        if "callback_query" in update:
            self.handle_callback(update["callback_query"])
            return
        message = update.get("message") or {}
        chat_id = str((message.get("chat") or {}).get("id", ""))
        text = str(message.get("text", ""))
        username = str((message.get("from") or {}).get("username", ""))
        if not chat_id or not text.startswith("/"):
            return
        try:
            self.handle_command(chat_id, text, username)
        except Exception as exc:
            log.warning("command %s failed: %s", text, exc)
            try:
                self.tg.send_message(chat_id, "⚠️ وێبەکە وەڵام ناداتەوە، کەمێکی تر هەوڵ بدەرەوە.")
            except Exception:
                pass

    # -- main loop ---------------------------------------------------------
    def run_forever(self) -> None:
        backoff = 2.0
        log.info("Bot starting — API %s, poll every %ss (one bot, all clinics)",
                 self.cfg.api_url, self.cfg.poll_seconds)
        while True:
            try:
                now = time.monotonic()
                if now - self._last_ping >= 60:
                    info = self.api.ping()  # heartbeat: Settings shows bot online
                    self._last_ping = now
                    log.info("ping ok — pending notifications %s, linked chats %s",
                             info.get("pending_notifications"), info.get("linked_chats"))
                if now - self._last_poll >= self.cfg.poll_seconds:
                    sent = self.poll_notifications()
                    if sent:
                        log.info("sent %d notification(s)", sent)
                    self._last_poll = now
                for update in self.tg.get_updates(self.offset, timeout=10):
                    self.offset = max(self.offset, int(update.get("update_id", 0)) + 1)
                    self.handle_update(update)
                backoff = 2.0
            except KeyboardInterrupt:
                log.info("Stopped by user.")
                return
            except Exception as exc:
                # Never crash: website down, Telegram down, bad config reply...
                log.warning("loop error: %s — retrying in %.0fs", exc, backoff)
                time.sleep(backoff)
                backoff = min(backoff * 2, 60.0)


def main() -> int:
    logging.basicConfig(
        level=logging.INFO,
        format="%(asctime)s %(levelname)s %(message)s",
        handlers=[
            logging.StreamHandler(sys.stdout),
            logging.FileHandler(BASE_DIR / "bot.log", encoding="utf-8"),
        ],
    )
    cfg = Config.load()
    bot = DentalBot(cfg, ApiClient(cfg), TelegramClient(cfg.bot_token))
    bot.run_forever()
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
