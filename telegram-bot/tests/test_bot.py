"""Unit tests for the Mechavision Dental bot (no network, no real token).

Run:  python -m unittest discover -s tests -v
"""
import sys
import unittest
from pathlib import Path
from unittest.mock import MagicMock

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))

import bot as botmod


def make_cfg():
    return botmod.Config(api_url="https://clinic.example/api-bot.php",
                         bot_secret="secret", bot_token="123:fake", poll_seconds=5)


class FakeResponse:
    def __init__(self, status_code=200, data=None):
        self.status_code = status_code
        self._data = data or {}

    def json(self):
        return self._data

    def raise_for_status(self):
        if self.status_code >= 400:
            raise botmod.requests.HTTPError(str(self.status_code))


class TestConfig(unittest.TestCase):
    def test_parse_env_file(self):
        import tempfile
        with tempfile.TemporaryDirectory() as d:
            p = Path(d) / ".env"
            p.write_text(
                "# comment\nAPI_URL=https://x.example/api-bot.php\n"
                "BOT_SECRET=abc123\nBOT_TOKEN=123:tok\nPOLL_SECONDS=7\n",
                encoding="utf-8")
            cfg = botmod.Config.load(p)
            self.assertEqual(cfg.api_url, "https://x.example/api-bot.php")
            self.assertEqual(cfg.bot_secret, "abc123")
            self.assertEqual(cfg.poll_seconds, 7)

    def test_missing_config_rejected(self):
        import tempfile
        with tempfile.TemporaryDirectory() as d:
            p = Path(d) / ".env"
            p.write_text("API_URL=https://x.example/api-bot.php\n", encoding="utf-8")
            with self.assertRaises(SystemExit):
                botmod.Config.load(p)

    def test_placeholder_rejected(self):
        import tempfile
        with tempfile.TemporaryDirectory() as d:
            p = Path(d) / ".env"
            p.write_text("API_URL=https://x.example/api-bot.php\n"
                         "BOT_SECRET=PASTE_FROM_SETTINGS\nBOT_TOKEN=123:tok\n",
                         encoding="utf-8")
            with self.assertRaises(SystemExit):
                botmod.Config.load(p)


class TestApiClient(unittest.TestCase):
    def test_secret_header_and_action(self):
        session = MagicMock()
        session.post.return_value = FakeResponse(200, {"ok": True, "linked_chats": 2})
        api = botmod.ApiClient(make_cfg(), session=session)
        out = api.ping()
        self.assertEqual(out["linked_chats"], 2)
        _, kwargs = session.post.call_args
        self.assertEqual(kwargs["headers"]["X-Bot-Secret"], "secret")
        self.assertEqual(kwargs["json"]["action"], "ping")

    def test_401_raises_clear_error(self):
        session = MagicMock()
        session.post.return_value = FakeResponse(401, {"ok": False, "error": "unauthorized"})
        api = botmod.ApiClient(make_cfg(), session=session)
        with self.assertRaises(botmod.ApiError):
            api.ping()

    def test_chat_scoped_calls_send_chat_id(self):
        session = MagicMock()
        session.post.return_value = FakeResponse(200, {"ok": True, "appointments": []})
        api = botmod.ApiClient(make_cfg(), session=session)
        api.today("555")
        _, kwargs = session.post.call_args
        self.assertEqual(kwargs["json"]["chat_id"], "555")
        self.assertNotIn("clinic_id", kwargs["json"])


class TestBotRouting(unittest.TestCase):
    def make_bot(self):
        cfg = make_cfg()
        api = MagicMock()
        tg = MagicMock()
        return botmod.DentalBot(cfg, api, tg), api, tg

    def test_notifications_routed_only_to_own_clinic_chats(self):
        bot, api, tg = self.make_bot()
        api.pending_notifications.return_value = [
            {"id": 1, "message": "clinic A note", "appointment_id": 10,
             "needs_approval": True, "chat_ids": ["111", "112"]},
            {"id": 2, "message": "clinic B note", "appointment_id": None,
             "needs_approval": False, "chat_ids": ["222"]},
        ]
        sent = bot.poll_notifications()
        self.assertEqual(sent, 2)
        targets = [c.args[0] for c in tg.send_message.call_args_list]
        self.assertEqual(targets, ["111", "112", "222"])
        # Buttons only on the approval notification.
        self.assertIsNotNone(tg.send_message.call_args_list[0].args[2])
        self.assertIsNone(tg.send_message.call_args_list[2].args[2])
        api.mark_sent.assert_called_once_with([1, 2])

    def test_unlinked_chat_gets_link_text_not_data(self):
        bot, api, tg = self.make_bot()
        api.today.side_effect = botmod.ApiError("API error: chat_not_linked")
        bot.handle_command("999", "/today")
        tg.send_message.assert_called_once()
        self.assertIn("/start MV-", tg.send_message.call_args.args[1])

    def test_start_with_code_links(self):
        bot, api, tg = self.make_bot()
        api.link_chat.return_value = {"ok": True, "clinic_name": "Clinic A"}
        bot.handle_command("111", "/start MV-ABC234", username="shada")
        api.link_chat.assert_called_once_with("MV-ABC234", "111", "shada")
        self.assertIn("Clinic A", tg.send_message.call_args.args[1])

    def test_callback_passes_chat_id_for_server_check(self):
        bot, api, tg = self.make_bot()
        api.approve.return_value = {"ok": True, "changed": True, "status": "approved",
                                    "appointment": {"patient_name": "P", "appt_date": "2027-01-02",
                                                    "appt_time": "10:00:00", "status": "approved"}}
        bot.handle_callback({"id": "cb1", "data": "approve:10",
                             "message": {"chat": {"id": 111}, "message_id": 5}})
        api.approve.assert_called_once_with(10, "111")
        tg.edit_message.assert_called_once()


if __name__ == "__main__":
    unittest.main()
