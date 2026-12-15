"""Interactive Telegram association initiated by the organization's administrator."""

import asyncio
import json
import os
import sys


async def connect(data):
    from telethon import TelegramClient, errors
    from telethon.sessions import StringSession

    session = StringSession(data.get("session") or None)
    client = TelegramClient(
        session, int(os.environ["AFREE_TELEGRAM_API_ID"]), os.environ["AFREE_TELEGRAM_API_HASH"],
        timeout=5, request_retries=0, connection_retries=0,
        auto_reconnect=False, flood_sleep_threshold=0,
    )
    try:
        await client.connect()
        step = data["step"]
        if step == "phone":
            sent = await client.send_code_request(data["phone"])
            return {"status": "code", "session": session.save(), "code_hash": sent.phone_code_hash}
        if step == "code":
            try:
                await client.sign_in(phone=data["phone"], code=data["code"], phone_code_hash=data["code_hash"])
            except errors.SessionPasswordNeededError:
                return {"status": "password", "session": session.save()}
        elif step == "password":
            await client.sign_in(password=data["password"])
        else:
            return {"status": "failed"}
        user = await client.get_me()
        if user and not user.bot and user.phone and "+" + user.phone.removeprefix("+") == data["phone"]:
            return {"status": "connected", "account_id": str(user.id), "session": session.save()}
        return {"status": "failed"}
    except errors.FloodWaitError:
        return {"status": "limited"}
    except errors.RPCError as exc:
        return {"status": {
            "ApiIdInvalidError": "bad_api",
            "PhoneNumberInvalidError": "bad_phone",
            "PhoneNumberBannedError": "bad_phone",
            "PhoneCodeInvalidError": "bad_code",
            "PhoneCodeEmptyError": "bad_code",
            "PhoneCodeExpiredError": "expired",
            "PasswordHashInvalidError": "bad_password",
        }.get(type(exc).__name__, "failed")}
    finally:
        await client.disconnect()


if __name__ == "__main__":
    try:
        print(json.dumps(asyncio.run(connect(json.load(sys.stdin)))))
    except ImportError:
        print('{"status":"unavailable"}')
    except Exception:
        print('{"status":"failed"}')
