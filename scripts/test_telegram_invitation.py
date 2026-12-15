import asyncio
import io
import json
import os
import tempfile
import unittest
from pathlib import Path
from unittest.mock import AsyncMock, patch

from telethon import errors, functions, types

import telegram_invitation


class TelegramInvitationTest(unittest.TestCase):
    def send(self, account, resolver_error=None):
        payload = {"phone": "+237600000000", "link": "https://erp.example.org/inscription/example", "code": "012345"}
        calls = []

        async def request(method):
            calls.append(method)
            if isinstance(method, functions.contacts.ResolvePhoneRequest):
                if resolver_error:
                    raise resolver_error(request=method)
                return types.contacts.ResolvedPeer(
                    peer=types.PeerUser(77), chats=[], users=[types.User(id=77, access_hash=99)]
                )
            if not isinstance(method, functions.messages.SendMessageRequest):
                raise AssertionError("Unexpected Telegram method")
            return None

        with tempfile.TemporaryDirectory() as folder:
            session = Path(folder, "invitations.session")
            session.touch()
            env = {"AFREE_TELEGRAM_SESSION": str(session), "AFREE_TELEGRAM_API_ID": "12345",
                   "AFREE_TELEGRAM_API_HASH": "a" * 32, "AFREE_TELEGRAM_ACCOUNT_ID": "42"}
            with patch.dict(os.environ, env), patch("sys.stdin", io.StringIO(json.dumps(payload))), patch("telethon.TelegramClient") as client:
                fake = client.return_value
                fake.connect = AsyncMock()
                fake.disconnect = AsyncMock()
                fake.get_me = AsyncMock(return_value=account)
                fake.side_effect = request
                result = asyncio.run(telegram_invitation.run("send"))
        return result, calls

    def test_send_resolves_phone_and_uses_a_single_private_message(self):
        result, calls = self.send(types.User(id=42))
        self.assertEqual(result, "sent")
        self.assertEqual(len(calls), 2)
        self.assertEqual(calls[0].phone, "+237600000000")
        self.assertEqual(calls[1].peer.user_id, 77)
        self.assertIn("https://erp.example.org/inscription/example", calls[1].message)
        self.assertIn("012345", calls[1].message)
        self.assertTrue(calls[1].no_webpage)

    def test_wrong_account_or_bot_never_sends(self):
        for account in (types.User(id=14), types.User(id=42, bot=True)):
            self.assertEqual(self.send(account), ("not_connected", []))

    def test_invisible_phone_is_not_sent(self):
        result, calls = self.send(types.User(id=42), errors.PhoneNotOccupiedError)
        self.assertEqual(result, "unreachable")
        self.assertEqual(len(calls), 1)


if __name__ == "__main__":
    unittest.main()
