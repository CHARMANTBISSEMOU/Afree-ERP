"""Optional MTProto transport for Afree-ERP invitations (no bot)."""

import asyncio
import getpass
import json
import os
import re
import secrets
import sys
from pathlib import Path


def prompt_phone():
    print("Numéro du compte dédié : ", end="", file=sys.stderr, flush=True)
    return input()


async def run(mode):
    try:
        from telethon import TelegramClient, errors, functions, types, utils
        from telethon.sessions import StringSession
    except ImportError:
        return "unavailable"

    payload = json.load(sys.stdin) if mode == "send" else {}
    stored = payload.get("session")
    session = Path(os.environ["AFREE_TELEGRAM_SESSION"])
    if not session.is_absolute() or session.suffix != ".session":
        return "not_connected"
    if mode == "send" and not stored and not session.is_file():
        return "not_connected"

    if mode == "authorize":
        if os.name != "nt":
            os.umask(0o077)
        session.parent.mkdir(parents=True, exist_ok=True)

    client = TelegramClient(
        StringSession(stored) if stored else str(session),
        int(os.environ["AFREE_TELEGRAM_API_ID"]),
        os.environ["AFREE_TELEGRAM_API_HASH"],
        timeout=6,
        request_retries=0,
        connection_retries=0,
        auto_reconnect=False,
        flood_sleep_threshold=0,
    )
    if hasattr(client.session, "save_entities"):
        client.session.save_entities = False

    try:
        if mode == "authorize":
            await client.start(phone=prompt_phone,
                               code_callback=lambda: getpass.getpass("Code Telegram : "))
            account = await client.get_me()
            if not account or account.bot:
                return "not_connected"
            return f"AFREE_TELEGRAM_ACCOUNT_ID={account.id}"

        phone, link, code = (payload[key] for key in ("phone", "link", "code"))
        if not re.fullmatch(r"\+[1-9][0-9]{6,14}", phone) or not re.fullmatch(r"[0-9]{6}", code):
            return "unavailable"

        await client.connect()
        account = await client.get_me()
        if not account or account.bot or account.id != int(os.environ["AFREE_TELEGRAM_ACCOUNT_ID"]):
            return "not_connected"

        # Resolve the number without adding it to the account's contacts.
        resolved = await client(functions.contacts.ResolvePhoneRequest(phone=phone))
        if not isinstance(resolved.peer, types.PeerUser):
            return "unreachable"
        user = next((item for item in resolved.users if item.id == resolved.peer.user_id), None)
        if not isinstance(user, types.User) or user.deleted or user.bot or user.id == account.id:
            return "unreachable"
        await client(functions.messages.SendMessageRequest(
            peer=utils.get_input_peer(user),
            message=f"Vous êtes invité à rejoindre une organisation sur Afree-ERP.\n\n"
                    f"Lien d’inscription : {link}\nCode : {code}\n\n"
                    f"Invitation personnelle, valable 24 heures.",
            no_webpage=True,
            random_id=secrets.randbits(63),
        ))
        return "sent"
    except errors.FloodWaitError:
        return "rate_limited"
    except errors.UnauthorizedError:
        return "not_connected"
    except errors.RPCError as exc:
        # Do not expose Telegram exceptions, phone numbers, or invitation secrets.
        if type(exc).__name__ in {
            "PhoneNotOccupiedError", "PhoneNumberInvalidError", "UserPrivacyRestrictedError",
            "UserIsBlockedError", "YouBlockedUserError", "UserNotMutualContactError",
            "ChatWriteForbiddenError", "PremiumAccountRequiredError", "InputUserDeactivatedError",
            "PeerIdInvalidError",
        }:
            return "unreachable"
        if type(exc).__name__ in {"PeerFloodError", "FloodPremiumWaitError"}:
            return "rate_limited"
        return "unknown"
    finally:
        await client.disconnect()


if __name__ == "__main__":
    mode = sys.argv[1] if len(sys.argv) == 2 else ""
    if mode not in {"authorize", "send"} or (mode == "authorize" and not sys.stdin.isatty()):
        sys.exit(2)
    try:
        status = asyncio.run(run(mode))
    except Exception:
        status = "unknown"
    print(status)
    if mode == "authorize" and not status.startswith("AFREE_TELEGRAM_ACCOUNT_ID="):
        sys.exit(1)
