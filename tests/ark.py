"""Pretended ARK server: the console answers, files and habits this extension works with, and nothing else.

Written after ark.wiki.gg (Server configuration, Console commands). The exact form of the ListPlayers answer is not documented; "0. Name, id" is
what this and the extension assume. It is not the game: what the real one does can differ.
"""
import os, re, signal, sys, threading, time
from pathlib import Path

home = Path("/home/container")
os.chdir(home)
line = " ".join(sys.argv[1:])
wine = "ArkAscendedServer" in line
config = home / "ShooterGame/Saved/Config" / ("WindowsServer" if wine else "LinuxServer")
saves = home / "ShooterGame/Saved/SavedArks"
config.mkdir(parents=True, exist_ok=True)
(home / ("ShooterGame/Binaries/" + ("Win64" if wine else "Linux"))).mkdir(parents=True, exist_ok=True)
for name, start in (("GameUserSettings.ini", "[ServerSettings]\r\nXPMultiplier=1.0\r\nSomethingUnknown = kept as it is ; yes\r\n\r\n[SessionSettings]\r\nSessionName=Test\r\n"),
                    ("Game.ini", "; our own comment\n[/Script/ShooterGame.ShooterGameMode]\nEggHatchSpeedMultiplier=1.0\n")):
    if not (config / name).exists():
        (config / name).write_bytes(start.encode())
# The game keeps its settings in memory and writes the file back when it stops: a change made meanwhile is lost.
held = {name: (config / name).read_bytes() for name in ("GameUserSettings.ini", "Game.ini")}
chosen = line.split()[1].split("?")[0] if len(line.split()) > 1 else "TheIsland"
flags = dict(re.findall(r"(?<!\S)-(\w+)=?(\S*)", line))
world = saves / chosen if wine else saves
online = {"76561198000000001": "Alma", "76561198000000002": "Benno the brick [EU]", "76561198000000003": "ياسمين"}


def say(text):
    print(text, flush=True)


def save():
    world.mkdir(parents=True, exist_ok=True)
    (world / f"{chosen}.ark").write_text(f"world {chosen} {time.time()} " + "x" * 40000)
    for ident in online:
        path = world / f"{ident}.arkprofile"
        path.exists() or path.write_text("character " + ident)
    (world / "1234567.arktribe").exists() or (world / "1234567.arktribe").write_text("tribe")


if not list(world.glob("*.ark")):
    save()
    (world / f"{chosen}_01.01.2026_10.00.00.ark").write_text("an older copy")
    (world / "PlayerNotes.txt").write_text("a file nobody knows")


def stop(*_):
    save()
    for name, content in held.items():
        # The game writes its numbers back with six places: 20 becomes 20.000000.
        content = re.sub(rb"(?m)^(\w+(?:Multiplier|Scale)[ \t]*=[ \t]*)(\d+(?:\.\d+)?)(?=\r?$)", lambda m: m[1] + b"%.6f" % float(m[2]), content)
        (config / name).write_bytes(content)
    say("Server stopped")
    os._exit(0)


signal.signal(signal.SIGTERM, stop)
signal.signal(signal.SIGINT, stop)
say(f"Command line: {line}")
# A file "slow" holds the seconds this server takes to come up, so the panel sees it "starting".
if Path("slow").exists():
    time.sleep(float(Path("slow").read_text()))
say("Server ready")
for raw in sys.stdin:
    command = raw.strip()
    word, _, rest = command.partition(" ")
    if word == "ListPlayers":
        if online:
            for at, (ident, name) in enumerate(online.items()):
                say(f"{at}. {name}, {ident}")
        else:
            say("No Players Connected")
    elif word == "ServerChat":
        say(f"SERVER: {rest}")
    elif word == "SaveWorld":
        save()
        say("World Saved")
    elif word == "DestroyWildDinos":
        say("All Wild Dinos Destroyed")
    elif word in ("KickPlayer", "BanPlayer"):
        online.pop(rest, None)
        say(f"{rest} {'Kicked' if word == 'KickPlayer' else 'Banned'}")
    elif word == "UnbanPlayer":
        say(f"{rest} Unbanned")
    elif word == "SetTimeOfDay":
        say(f"Time set to {rest}")
    elif word == "empty":
        online.clear()
        say("ok")
    elif word == "many":
        for i in range(int(rest)):
            (world / f"{76561190000000000 + i}.arkprofile").write_text("c")
        say("Made them")
    elif word == "DoExit":
        stop()
    else:
        say(f"Unknown command {word}")
    with open("commands.txt", "a", encoding="utf8") as log:
        log.write(command + "\n")
stop()
