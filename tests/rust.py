"""Pretended server of the game: the files, the settings and the answers this extension works with, and nothing else.

Its answers are written after the wiki of Facepunch and the source of Oxide and Carbon. It is not the game: what the real one does can differ.
"""
import base64, json, os, random, re, signal, sys, threading, time
from pathlib import Path

home = Path(os.environ.get("RUST_HOME", "/home/container"))
os.chdir(home)
line = " ".join(sys.argv[1:])
log = open("latest.log", "w", buffering=1, encoding="utf8")
online = {"76561198000000001": "Alma", "76561198000000002": "Benno \"the brick\" [EU]", "76561198000000003": "ياسمين"}
loaded, groups, stopping = {}, {"default": [set(), set()], "admin": [set(), set()]}, False


def say(text):
    print(text, flush=True)
    log.write(text + "\n")


def option(name, default=""):
    found = re.search(rf'[+-]{re.escape(name)}\s+(?:"([^"]*)"|(\S+))', " ".join(f'"{a}"' if " " in a or a == "" else a for a in sys.argv[1:]))
    return (found[1] if found[1] is not None else found[2]) if found else default


identity = home / "server" / option("server.identity", "my_server_identity")
cfg = identity / "cfg"
cfg.mkdir(parents=True, exist_ok=True)


def settings():
    path = cfg / "server.cfg"
    return dict(re.findall(r'^\s*([a-z]\w*\.\w+)\s+"?([^"\n]*)"?\s*$', path.read_text("utf8") if path.exists() else "", re.M))


said = settings()
value = lambda name, default: said.get(name) or option(name, default)
seed, size, url = value("server.seed", "1337"), value("server.worldsize", "4500"), value("server.levelurl", "")
name = "custom.map" if url else f"proceduralmap.{size}.{seed}.281"
world = [f"{name}.map", f"{name}.sav", f"{name}.sav.1", f"{name}.sav.2", "sv.files.281.db", "player.states.281.db", "player.states.281.db-wal", "relationship.281.db", "clans.281.db", "proceduralmap.navmesh",
         "player.blueprints.5.db", "player.blueprints.5.db-wal", "player.deaths.5.db", "player.identities.5.db", "player.tokens.db", "companion.id"]


def save(old=False):
    for one in world:
        path = identity / one
        if not path.exists() or (one.endswith(".sav") and not old):
            path.write_text(f"{one} {time.time()} " + "x" * random.randint(2000, 90000))


mod = os.environ.get("FRAMEWORK", "vanilla")
mods = {"oxide": ("oxide/plugins", "oxide/config", "oxide/data", "oxide."), "carbon": ("carbon/plugins", "carbon/configs", "carbon/data", "c.")}.get(mod)
if mods:
    for folder in mods[:3]:
        Path(folder).mkdir(parents=True, exist_ok=True)
    for one in (f"{mod}.users.data", f"{mod}.groups.data"):
        (Path(mods[2]) / one).touch()


def facts(path):
    found = re.search(r'Info\(\s*"([^"]*)"\s*,\s*"([^"]*)"\s*,\s*"([^"]*)"', path.read_text("utf8", "replace"))
    return found.groups() if found else None


def load(name):
    path = Path(mods[0]) / f"{name}.cs"
    if not path.exists():
        return
    about = facts(path)
    if about is None or "BROKEN" in path.read_text("utf8", "replace"):
        loaded[name] = "Failed to compile: ; expected | Line: 12, Pos: 5"
        return say(f"Error while compiling {name}: ; expected | Line: 12, Pos: 5")
    if "KEEPSOLD" in path.read_text("utf8", "replace") and isinstance(loaded.get(name), tuple):
        # As Oxide does it when it has a version that ran: that one goes on, and only the console says so.
        return say(f"Error while compiling {name}: ; expected | Line: 12, Pos: 5")
    config = Path(mods[1]) / f"{name}.json"
    if not config.exists():
        config.write_text('{\n  "Enabled": true,\n  "Seconds": 5.0,\n  "Owner": 76561198000000001,\n  "Message": "Hello <color=#ff0000>you</color>",\n  "Items": [\n    "wood",\n    "stones"\n  ],\n  "Limits": {\n    "vip": 10,\n    "default": 2\n  }\n}')
    (Path(mods[2]) / f"{name}.json").touch()
    loaded[name] = about
    say(f"Loaded plugin {about[0]} v{about[2]} by {about[1]}")


def offered():
    """What the loaded plugins register, like the real frameworks: without a plugin there is nothing."""
    code = [(Path(mods[0]) / f"{f}.cs").read_text("utf8", "replace") for f, about in sorted(loaded.items()) if isinstance(about, tuple)]
    return [right for one in code for right in re.findall(r'RegisterPermission\("([^"]+)"', one)]


def watch():
    seen = {}
    while mods and not stopping:
        now = {p.stem: p.stat().st_mtime for p in Path(mods[0]).glob("*.cs")}
        for name in now:
            if seen.get(name) != now[name]:
                load(name)
        for name in seen.keys() - now.keys():
            loaded.pop(name, None)
            say(f"Unloaded plugin {name}")
        seen = now
        time.sleep(1)


def plugins():
    files = sorted(p.stem for p in Path(mods[0]).glob("*.cs"))
    good = [f for f in files if isinstance(loaded.get(f), tuple)]
    bad = [f for f in files if isinstance(loaded.get(f), str)]
    off = [f for f in files if f not in loaded]
    if mod == "oxide":
        if not files:
            return say("No plugins are currently available")
        out = [f"Listing {len(files)} plugins:"]
        for f in good:
            out.append(f'  {len(out):02} "{loaded[f][0]}" ({loaded[f][2]}) by {loaded[f][1]} (0.04s / 12 KB) - {f}.cs')
        for f in off + bad:
            out.append(f"  {len(out):02} {f} - {loaded.get(f, 'Unloaded')}")
        return say("\n".join(out))
    out = ["#  package       author       version  hook time  memory usage"]
    out += [f"   {loaded[f][0]:<20}  {loaded[f][1]:<14}  v{loaded[f][2]}   0ms   12kb" for f in good]
    out += [f"*  unloaded plugins ({len(off)})"] + [f"   {f}.cs" for f in off]
    out += [f"*  failed plugins ({len(bad)})   line   stacktrace"] + [f"   {f}.cs    12:5   ; expected" for f in bad]
    say("\n".join(out))


def framework(text):
    word, _, rest = text.partition(" ")
    args = rest.split()
    if word == "plugins":
        return plugins()
    if word == "version":
        return say("Oxide.Rust Version: 2.0.7000\nOxide.Rust Branch: master" if mod == "oxide" else "Carbon v2.0.150.0 [release]")
    if word in ("load", "unload", "reload") and args:
        if word != "load":
            loaded.pop(args[0], None)
            say(f"Unloaded plugin {args[0]}")
        return load(args[0]) if word != "unload" else None
    if word == "show" and args[:1] == ["groups"]:
        return say("Groups:\n" + ("" if mod == "oxide" else " ") + ", ".join(groups))
    if word == "show" and args[:1] == ["perms"]:
        return say("Permissions:\n" + ("" if mod == "oxide" else " ") + ", ".join(offered()))
    if word == "show" and args[:1] == ["group"] and args[1] in groups:
        people, may = (", ".join(sorted(x)) for x in groups[args[1]])
        if mod == "oxide":
            return say(f"Group '{args[1]}' players:\n{people or 'No players currently in group'}\n\nGroup '{args[1]}' permissions:\n{may or 'No permissions currently granted'}")
        return say(f"Group {args[1]} has {len(groups[args[1]][0])} users:\n  {people}\nand has {len(groups[args[1]][1])} permissions:\n  {may}")
    if word in ("grant", "revoke") and args[0] == "group":
        if args[1] not in groups:
            return say(f"Group '{args[1]}' doesn't exist")
        if args[2] not in offered() and "*" not in args[2]:
            return say(f"Permission '{args[2]}' doesn't exist")
        getattr(groups[args[1]][1], "add" if word == "grant" else "discard")(args[2])
        return say(f"Group '{args[1]}' {'granted' if word == 'grant' else 'revoked'} permission '{args[2]}'")
    if word == "group" and args[0] == "add":
        groups[args[1]] = [set(), set()]
        return say(f"Group '{args[1]}' created")
    if word == "group" and args[0] == "remove":
        groups.pop(args[1], None)
        return say(f"Group '{args[1]}' deleted")
    if word == "usergroup":
        getattr(groups[args[2]][0], args[0].replace("remove", "discard"))(args[1])
        return say(f"Player '{args[1]}' {'added to' if args[0] == 'add' else 'removed from'} group: {args[2]}")
    say(f"Command '{mods[3]}{text}' not found")


# What our helper keeps about whoever is there: enough to look at, to change and to look again.
began, bodies, muted = int(time.time()), {}, set()
kinds = {"wood": ("Wood", 2, 1000), "stones": ("Stones", 2, 1000), "rifle.ak": ("Assault Rifle", 0, 1), "metal.facemask": ("Metal Facemask", 4, 1), "bandage": ("Bandage", 7, 3),
    "metal.fragments": ("Metal Fragments", 2, 1000), "scrap": ("Scrap", 2, 1000), "lowgradefuel": ("Low Grade Fuel", 2, 500), "ammo.rifle": ("5.56 Rifle Ammo", 8, 128), "syringe.medical": ("Medical Syringe", 6, 2),
    "bearmeat.cooked": ("Cooked Bear Meat", 7, 20), "hatchet": ("Hatchet", 5, 1), "pistol.revolver": ("Revolver", 0, 1), "furnace": ("Furnace", 2, 1), "lock.code": ("Code Lock", 1, 10), "door.hinged.metal": ("Sheet Metal Door", 1, 1), "roadsign.jacket": ("Road Sign Jacket", 4, 1)}


class No(Exception):
    pass


def body(who):
    if who not in online:
        raise No("nobody")
    return bodies.setdefault(who, {"health": 87.5, "food": 320.0, "water": 90.0, "x": 120.0, "z": -340.0, "dead": False, "next": 100, "bag": {
        "wear": [[0, "11", "metal.facemask", 1, 80.0, 100.0]], "belt": [[0, "12", "rifle.ak", 1, 20.0, 100.0]], "main": [[0, "13", "wood", 500, None, None], [3, "14", "stones", 1000, None, None]], "pack": None}})


def desk(what, sent):
    who = str(sent.get("id", ""))
    if what == "hello":
        return {"version": loaded["ZrzurDesk"][2], "since": began, "known": len(online)}
    if what == "items":
        return {"items": [[short, *about] for short, about in kinds.items()]}
    if what == "map":
        return {"size": int(size), "places": [["Outpost", 100, 200], ["Lighthouse", -900, 1200]]}
    if what == "people":
        old = [["76561198000000009", "Gone", began - 9000, began - 5000, 4000, 2, 3]]
        return {"online": [[i, n, 88, 23, 754, began, 754, 1, 0, 120, -340] for i, n in online.items()], "known": [p for p in old if p[3] > sent.get("since", 0)], "began": began, "more": False, "sleeping": 0}
    if what == "person":
        if who not in online:
            return {"name": None, "since": began, "counted": None, "body": None, "bag": None}
        one = body(who)
        slots = {part: None if box is None else {"size": {"wear": 8, "belt": 6, "main": 24}[part], "items": [[p, uid, short, kinds[short][0], many, now, most, None] for p, uid, short, many, now, most in box]} for part, box in one["bag"].items()}
        return {"name": online[who], "since": began, "counted": {"first": began, "last": int(time.time()), "played": 754, "kills": 1, "deaths": 0}, "bag": slots, "body": {
            "online": True, "sleeping": False, "dead": one["dead"], "wounded": False, "health": one["health"], "health_most": 100, "food": one["food"], "food_most": 500, "water": one["water"], "water_most": 250, "bleeding": 0,
            "radiation": 0, "temperature": 21.5, "wet": 0, "x": one["x"], "y": 12, "z": one["z"], "grid": "K12", "ping": 23, "seconds": 754, "violations": 0.4, "muted": who in muted, "address": "203.0.113.7:51000"}}
    one = body(who)
    if what == "give":
        if sent["item"] not in kinds:
            raise No("item")
        used, free = {i[0] for i in one["bag"]["main"]}, None
        free = next((n for n in range(24) if n not in used), None)
        if free is None:
            raise No("room")
        one["next"] += 1
        one["bag"]["main"].append([free, str(one["next"]), sent["item"], sent["amount"], None, None])
        return {"given": sent["amount"], "wanted": sent["amount"], "name": kinds[sent["item"]][0]}
    if what == "take":
        for box in filter(None, one["bag"].values()):
            for item in box:
                if item[1] == str(sent["uid"]):
                    many = min(sent.get("amount", item[3]), item[3])
                    item[3] -= many
                    if not item[3]:
                        box.remove(item)
                    return {"taken": many, "name": kinds[item[2]][0]}
        raise No("moved")
    if what == "empty":
        if sent["part"] == "pack":
            raise No("part")
        parts = ["wear", "belt", "main"] if sent["part"] == "all" else [sent["part"]]
        many = sum(len(one["bag"][p]) for p in parts)
        for p in parts:
            one["bag"][p] = []
        return {"taken": many}
    if what != "act":
        raise No("unknown")
    do = sent["do"]
    if one["dead"] and do not in ("message", "mute", "unmute"):
        raise No("dead")
    if do == "to":
        there = body(str(sent["to"]))
        one["x"], one["z"] = there["x"], there["z"]
    elif do == "place":
        if max(abs(sent["x"]), abs(sent["z"])) > int(size) / 2:
            raise No("outside")
        one["x"], one["z"] = sent["x"], sent["z"]
    elif do in ("mute", "unmute"):
        (muted.add if do == "mute" else muted.discard)(who)
    else:
        one.update({"heal": {"health": 100.0}, "feed": {"food": 500.0}, "water": {"water": 250.0}, "hurt": {"health": max(0, one["health"] - sent.get("amount", 0))}, "kill": {"health": 0, "dead": True}, "message": {}}[do])
    return {"ok": True, "body": desk("person", {"id": who})["body"]}


def helper(rest):
    mark, what, *more = rest.split(" ")
    try:
        said = desk(what, json.loads(base64.b64decode(more[0])) if more else {})
    except No as no:
        said = {"no": str(no)}
    text = json.dumps(said, separators=(",", ":"))
    pieces = [text[n:n + 900] for n in range(0, len(text), 900)]
    for n, piece in enumerate(pieces):
        say(f"zrzurdesk:{mark}:{n + 1}/{len(pieces)}:{piece}")


people = {}
for file in ("users.cfg", "bans.cfg"):
    for kind, who, rest in re.findall(r"^(ownerid|moderatorid|banid) (\d+) ?(.*)$", (cfg / file).read_text("utf8") if (cfg / file).exists() else "", re.M):
        people[kind, who] = rest


def write():
    for file, kinds in (("users.cfg", ("ownerid", "moderatorid")), ("bans.cfg", ("banid",))):
        (cfg / file).write_text("".join(f"{k} {w} {r}\n" for (k, w), r in people.items() if k in kinds), "utf8")


def command(text):
    global stopping
    with open("commands.txt", "a", encoding="utf8") as told:
        told.write(text + "\n")
    word, _, rest = text.partition(" ")
    if mods and word.startswith(mods[3]):
        return framework(text[len(mods[3]):])
    if word == "quit":
        # Files hard.php puts there, to be a server that behaves badly.
        if Path("stubborn").exists():
            return say("Not now")
        if Path("once").exists():
            return Path("once").unlink()
        if Path("late").exists():
            for one in ("copy by hand.sav", "Log.2.txt"):
                (identity / one).write_text("made while stopping")
        stopping = True
        say("Saving...")
        save()
        os._exit(0)
    if word == "crash":
        os._exit(1)
    if word == "playerlist":
        return say(json.dumps([{"SteamID": i, "OwnerSteamID": "0", "DisplayName": n, "Ping": 23, "Address": "203.0.113.7:51000", "ConnectedSeconds": 754, "VoiationLevel": 0.0, "CurrentLevel": 0.0, "UnspentXp": 0.0, "Health": 87.5} for i, n in online.items()], indent=2, ensure_ascii=False))
    if word == "serverinfo":
        if Path("silent").exists():
            return
        return say(json.dumps({"Hostname": "A Rust Server", "MaxPlayers": 40, "Players": len(online), "Queued": 0, "Joining": 1, "ReservedSlots": 0, "EntityCount": 41230, "GameTime": time.strftime("%m/%d/%Y %H:%M:%S", time.gmtime()), "Uptime": int(time.time()) - began,
                               "Map": "Procedural Map", "Framerate": 58.0, "Memory": 3210, "MemoryUsageSystem": 5120, "Collections": 4, "NetworkIn": 4200, "NetworkOut": 90210, "Restarting": False,
                               "SaveCreatedTime": time.strftime("%m/%d/%Y %H:%M:%S", time.gmtime(began)), "Version": 2590, "Protocol": "2590.281.1"}, indent=2))
    if word == "zrzurdesk" and isinstance(loaded.get("ZrzurDesk"), tuple):
        return helper(rest)
    if word in ("mute", "unmute"):
        return None if rest in online else say("Player not found")
    if word == "inventory.giveto":
        who, item, amount = rest.split()
        if who not in online:
            return say("Couldn't find player!")
        return say("Invalid Item!" if item == "nonsense" else f" [ServerVar] giving {online[who]} {amount} x {item}")
    if word == "eventschedule.triggerevent":
        return None if Path("busy").exists() else say(f"[event] assets/some.prefab\nTriggered {rest}")
    if word == "join":
        online[rest.split()[0]] = rest.split()[1]
        return say(f"{rest.split()[1]} joined")
    if word == "many":
        online.update({str(76561198000001000 + n): f"Player {n}" for n in range(int(rest))})
        return say("ok")
    if word == "say":
        return say(f"[CHAT] SERVER: {rest}")
    if word in ("kick", "banid"):
        online.pop(rest.split()[0], None)
        if word == "banid":
            people["banid", rest.split()[0]] = rest.partition(" ")[2]
        return say(f"Kicked {rest}")
    if word == "unban":
        people.pop(("banid", rest), None)
        return say(f"Unbanned User: {rest}")
    if word in ("ownerid", "moderatorid"):
        people[word, rest.split()[0]] = rest.partition(" ")[2]
        return say(f"Added {word} {rest}")
    if word in ("removeowner", "removemoderator"):
        return say(f"Removed {rest}" if people.pop((word[6:] + "id", rest), None) is not None else f"User {rest} isn't there")
    if word == "server.writecfg":
        write()
        return say("Config Saved")
    if word == "server.save":
        save()
        return say("Saving complete")
    if word == "server.readcfg":
        return say("Server Config Loaded")
    if word == "env.time":
        return say(f'env.time: "{rest}"')
    say(f"Command '{word}' not found")


# An egg can also stop it with a signal.
signal.signal(signal.SIGINT, lambda *_: command("quit"))
say(f"Starting: {line}")
say(f"World seed {seed} size {size} {url}")
time.sleep(float(os.environ.get("RUST_WAIT", "2")))
save(old=True)
threading.Thread(target=watch, daemon=True).start()
say("Server startup complete")
while True:
    # Like the usual image: whatever arrives at once is one command.
    chunk = os.read(0, 65536)
    if not chunk:
        time.sleep(1)
        continue
    text = chunk.decode("utf8", "replace").strip()
    if text:
        command(text)
