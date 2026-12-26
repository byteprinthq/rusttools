// Zrzur Desk, the helper of "Tools for Rust" (Byteprint, https://zrzur.com). For Oxide (uMod) and for Carbon.
//
// It answers one command, "zrzurdesk", and only when the console of the server asks. Nobody in the game can use it, not even an owner.
// It opens no connection, asks nobody and changes nothing by itself. It counts play time, kills and deaths into its data file, and that is all.
// Without it the page works too, with what the plain game offers. To be rid of it, delete this file and data/ZrzurDesk.json.
//
// Copyright (c) 2026 Zrzur. PolyForm Perimeter License 1.0.0, https://polyformproject.org/licenses/perimeter/1.0.0
using System;
using System.Collections.Generic;
using System.Linq;
using System.Text;
using Newtonsoft.Json;
using Newtonsoft.Json.Linq;
using Oxide.Core;
using UnityEngine;

namespace Oxide.Plugins
{
    [Info("Zrzur Desk", "Zrzur", "1.1.0")]
    [Description("Answers the page Tools for Rust in the panel, through the console of the server only.")]
    public class ZrzurDesk : RustPlugin
    {
        private const string File = "ZrzurDesk";
        private const int Piece = 3000;
        private const int Most = 60;
        private const int Days = 90;

        private static readonly JsonSerializerSettings Plain = new JsonSerializerSettings { StringEscapeHandling = StringEscapeHandling.EscapeNonAscii, NullValueHandling = NullValueHandling.Include };

        private class Known
        {
            [JsonProperty("n")] public string Name = "";
            [JsonProperty("f")] public long First;
            [JsonProperty("l")] public long Last;
            [JsonProperty("s")] public long Played;
            [JsonProperty("k")] public int Kills;
            [JsonProperty("d")] public int Deaths;
        }

        private class Book
        {
            [JsonProperty("world")] public long World;
            [JsonProperty("since")] public long Since;
            [JsonProperty("people")] public Dictionary<ulong, Known> People = new Dictionary<ulong, Known>();
        }

        private Book book = new Book();

        /// <summary>From when on the time of somebody who is here is not yet written down.</summary>
        private readonly Dictionary<ulong, long> open = new Dictionary<ulong, long>();

        /// <summary>A word for the page: what was asked cannot be done, and why.</summary>
        private class No : Exception
        {
            public No(string word) : base(word) { }
        }

        private static long Now => DateTimeOffset.UtcNow.ToUnixTimeSeconds();

        #region What it counts

        private void OnServerInitialized()
        {
            try
            {
                book = Interface.Oxide.DataFileSystem.ReadObject<Book>(File) ?? new Book();
            }
            catch (Exception)
            {
                // A file somebody broke by hand: counting begins again.
                book = new Book();
            }
            if (book.People == null) book.People = new Dictionary<ulong, Known>();
            var world = new DateTimeOffset(DateTime.SpecifyKind(SaveRestore.SaveCreatedTime, DateTimeKind.Utc)).ToUnixTimeSeconds();
            if (book.World != world)
            {
                // A new world: kills and deaths start again, play time and the names stay.
                foreach (var one in book.People.Values) one.Kills = one.Deaths = 0;
                book.World = world;
                book.Since = Now;
            }
            foreach (var player in BasePlayer.activePlayerList) Came(player);
            // Who played before this was here left a body: written down as seen now, so that it can be opened.
            foreach (var player in BasePlayer.sleepingPlayerList) if (Real(player) && !book.People.ContainsKey(player.userID)) Of(player);
            Write();
        }

        private void OnPlayerConnected(BasePlayer player) => Came(player);

        private void OnPlayerDisconnected(BasePlayer player, string reason)
        {
            Count(player);
            open.Remove(player.userID);
        }

        private void OnPlayerDeath(BasePlayer player, HitInfo info)
        {
            if (!Real(player)) return;
            Of(player).Deaths++;
            var by = info?.InitiatorPlayer;
            if (by != null && by != player && Real(by)) Of(by).Kills++;
        }

        private void OnServerSave()
        {
            foreach (var player in BasePlayer.activePlayerList) Count(player);
            Write();
        }

        private void Unload()
        {
            foreach (var player in BasePlayer.activePlayerList) Count(player);
            Write();
        }

        private static bool Real(BasePlayer player) => player != null && !player.IsNpc && ((ulong)player.userID).IsSteamId();

        private Known Of(BasePlayer player)
        {
            Known one;
            if (!book.People.TryGetValue(player.userID, out one)) book.People[player.userID] = one = new Known { First = Now };
            one.Name = player.displayName ?? "";
            one.Last = Now;
            return one;
        }

        private void Came(BasePlayer player)
        {
            if (!Real(player)) return;
            Of(player);
            open[player.userID] = Now;
        }

        private void Count(BasePlayer player)
        {
            if (!Real(player)) return;
            long from;
            var one = Of(player);
            if (open.TryGetValue(player.userID, out from)) one.Played += Math.Max(0, Now - from);
            open[player.userID] = Now;
        }

        private void Write()
        {
            var old = Now - Days * 86400L;
            foreach (var id in book.People.Where(one => one.Value.Last < old).Select(one => one.Key).ToList()) book.People.Remove(id);
            Interface.Oxide.DataFileSystem.WriteObject(File, book);
        }

        #endregion

        #region The one command

        // zrzurdesk <mark> <what> [base64 of a JSON object]. The mark comes back with the answer, so that nothing written in the chat can pass for one.
        [ConsoleCommand("zrzurdesk")]
        private void Answer(ConsoleSystem.Arg arg)
        {
            // Whoever is in the game has a connection. The console of the server and its remote console have none.
            if (arg.Connection != null) return;
            var mark = arg.GetString(0);
            if (mark.Length < 8 || mark.Length > 32 || !mark.All(char.IsLetterOrDigit))
            {
                arg.ReplyWith("Zrzur Desk " + Version + ": the helper of the page Tools for Rust in your panel.");
                return;
            }
            object said;
            try
            {
                var sent = arg.HasArgs(3) ? JObject.Parse(Encoding.UTF8.GetString(Convert.FromBase64String(arg.GetString(2)))) : new JObject();
                said = Do(arg.GetString(1), sent);
            }
            catch (No no)
            {
                said = new { no = no.Message };
            }
            catch (Exception problem)
            {
                PrintError(problem.ToString());
                said = new { no = "helper" };
            }
            Say(arg, mark, JsonConvert.SerializeObject(said, Plain));
        }

        private static void Say(ConsoleSystem.Arg arg, string mark, string text)
        {
            var count = Math.Max(1, (text.Length + Piece - 1) / Piece);
            if (count > Most)
            {
                text = "{\"no\":\"long\"}";
                count = 1;
            }
            var all = new StringBuilder();
            for (var n = 0; n < count; n++)
            {
                if (n > 0) all.Append('\n');
                all.Append("zrzurdesk:").Append(mark).Append(':').Append(n + 1).Append('/').Append(count).Append(':').Append(text, n * Piece, Math.Min(Piece, text.Length - n * Piece));
            }
            arg.ReplyWith(all.ToString());
        }

        private object Do(string what, JObject sent)
        {
            switch (what)
            {
                case "hello": return new { version = Version.ToString(), since = book.Since, known = book.People.Count };
                case "people": return People((long?)sent["since"] ?? 0, (string)sent["after"] ?? "0");
                case "person": return Person(Id(sent));
                case "items": return Items();
                case "map": return Places();
                case "give": return Give(Body(sent), sent);
                case "take": return Take(Body(sent), sent);
                case "empty": return Empty(Body(sent), (string)sent["part"]);
                case "act": return Act(Body(sent), sent);
                default: throw new No("unknown");
            }
        }

        private static ulong Id(JObject sent)
        {
            ulong id;
            if (!ulong.TryParse((string)sent["id"], out id)) throw new No("nobody");
            return id;
        }

        /// <summary>Somebody who plays, or whose body sleeps on the map.</summary>
        private static BasePlayer Body(JObject sent) => BasePlayer.FindAwakeOrSleepingByID(Id(sent)) ?? throw new No("nobody");

        private static BasePlayer Alive(BasePlayer player) => player.IsDead() ? throw new No("dead") : player;

        #endregion

        #region Looking

        /// <summary>Everybody who is here now, and those written down whose last visit is later than "since", the oldest first, 400 at a time.</summary>
        private object People(long since, string after)
        {
            ulong last;
            ulong.TryParse(after, out last);
            foreach (var player in BasePlayer.activePlayerList) Count(player);
            var here = new HashSet<ulong>(BasePlayer.activePlayerList.Select(one => (ulong)one.userID));
            var found = book.People.Where(one => !here.Contains(one.Key) && (one.Value.Last > since || (one.Value.Last == since && one.Key > last))).OrderBy(one => one.Value.Last).ThenBy(one => one.Key).Take(401).ToList();
            return new
            {
                online = BasePlayer.activePlayerList.Where(Real).Select(one =>
                {
                    var known = Of(one);
                    return new object[] { one.UserIDString, one.displayName, Mathf.CeilToInt(one.health), Ping(one), Seconds(one), known.First, known.Played, known.Kills, known.Deaths, Mathf.RoundToInt(one.transform.position.x), Mathf.RoundToInt(one.transform.position.z) };
                }),
                known = found.Take(400).Select(one => new object[] { one.Key.ToString(), one.Value.Name, one.Value.First, one.Value.Last, one.Value.Played, one.Value.Kills, one.Value.Deaths }),
                began = book.Since,
                more = found.Count > 400,
                sleeping = BasePlayer.sleepingPlayerList.Count,
            };
        }

        private static int Ping(BasePlayer player) => player.IsConnected ? Network.Net.sv.GetAveragePing(player.Connection) : 0;

        private static int Seconds(BasePlayer player) => player.IsConnected ? (int)player.Connection.GetSecondsConnected() : 0;

        private object Person(ulong id)
        {
            Known known;
            book.People.TryGetValue(id, out known);
            var player = BasePlayer.FindAwakeOrSleepingByID(id);
            if (player != null && player.IsConnected && Real(player))
            {
                Count(player);
                known = Of(player);
            }
            return new
            {
                name = player?.displayName ?? known?.Name,
                since = book.Since,
                counted = known == null ? null : new { first = known.First, last = known.Last, played = known.Played, kills = known.Kills, deaths = known.Deaths },
                body = player == null ? null : Condition(player),
                bag = player?.inventory == null ? null : new { wear = Slots(player.inventory.containerWear), belt = Slots(player.inventory.containerBelt), main = Slots(player.inventory.containerMain), pack = Slots(Pack(player)) },
            };
        }

        private static object Condition(BasePlayer player)
        {
            var place = player.transform.position;
            var needs = player.metabolism;
            return new
            {
                online = player.IsConnected,
                sleeping = player.IsSleeping(),
                dead = player.IsDead(),
                wounded = player.IsWounded(),
                health = Round(player.health),
                health_most = Round(player.MaxHealth()),
                food = Round(needs.calories.value),
                food_most = Round(needs.calories.max),
                water = Round(needs.hydration.value),
                water_most = Round(needs.hydration.max),
                bleeding = Round(needs.bleeding.value),
                radiation = Round(needs.radiation_poison.value),
                temperature = Round(needs.temperature.value),
                wet = Round(needs.wetness.value * 100f),
                x = Round(place.x),
                y = Round(place.y),
                z = Round(place.z),
                grid = MapHelper.PositionToString(place),
                ping = Ping(player),
                seconds = Seconds(player),
                violations = Round(player.ViolationLevel),
                muted = player.HasPlayerFlag(BasePlayer.PlayerFlags.ChatMute),
                address = player.IsConnected ? player.Connection.ipaddress : null,
            };
        }

        private static double Round(float value) => float.IsNaN(value) || float.IsInfinity(value) ? 0 : Math.Round(value, 1);

        /// <summary>A backpack is an item that is worn, with a container of its own inside.</summary>
        private static ItemContainer Pack(BasePlayer player) => player.inventory.containerWear?.itemList.FirstOrDefault(item => item.IsBackpack())?.contents;

        private static object Slots(ItemContainer box) => box == null ? null : new
        {
            size = box.capacity,
            items = box.itemList.OrderBy(item => item.position).Select(item => new object[]
            {
                item.position, item.uid.Value.ToString(), item.info.shortname, item.name ?? item.info.displayName.english, item.amount,
                item.hasCondition ? (object)Round(item.condition) : null, item.hasCondition ? (object)Round(item.info.condition.max) : null,
                item.IsBlueprint() ? item.blueprintTargetDef?.displayName.english : null,
            }),
        };

        /// <summary>Every item this version of the game knows, by its own names.</summary>
        private static object Items() => new { items = ItemManager.itemList.Where(one => !one.hidden).Select(one => new object[] { one.shortname, one.displayName.english, (int)one.category, one.stackable }) };

        private static object Places() => new
        {
            size = World.Size,
            seed = World.Seed,
            places = TerrainMeta.Path.Monuments.Where(one => one != null && one.shouldDisplayOnMap).Take(120).Select(one => new object[] { one.displayPhrase.english.Trim(), Mathf.RoundToInt(one.transform.position.x), Mathf.RoundToInt(one.transform.position.z) }),
        };

        #endregion

        #region Doing

        private static ItemContainer Part(BasePlayer player, string part)
        {
            var bag = player.inventory;
            var box = part == "wear" ? bag.containerWear : part == "belt" ? bag.containerBelt : part == "main" ? bag.containerMain : part == "pack" ? Pack(player) : null;
            return box ?? throw new No("part");
        }

        private static object Give(BasePlayer player, JObject sent)
        {
            Alive(player);
            var kind = ItemManager.FindItemDefinition((string)sent["item"] ?? "");
            if (kind == null) throw new No("item");
            var want = Math.Max(1, Math.Min(1000000, (int?)sent["amount"] ?? 1));
            var left = want;
            // A slot of this person's bag holds one stack. What finds no place is not made: nothing lands on the ground.
            for (var turn = 0; left > 0 && turn < 60; turn++)
            {
                var item = ItemManager.Create(kind, Math.Min(left, Math.Max(1, kind.stackable)));
                if (item == null) throw new No("item");
                var before = item.amount;
                if (!item.MoveToContainer(player.inventory.containerMain) && !item.MoveToContainer(player.inventory.containerBelt))
                {
                    left -= before - item.amount;
                    item.Remove();
                    break;
                }
                left -= before;
            }
            ItemManager.DoRemoves();
            if (left == want) throw new No("room");
            return new { given = want - left, wanted = want, name = kind.displayName.english };
        }

        private static object Take(BasePlayer player, JObject sent)
        {
            ulong uid;
            ulong.TryParse((string)sent["uid"], out uid);
            var boxes = new[] { player.inventory.containerMain, player.inventory.containerBelt, player.inventory.containerWear, Pack(player) };
            var item = boxes.Where(box => box != null).SelectMany(box => box.itemList).FirstOrDefault(one => one.uid.Value == uid);
            if (item == null) throw new No("moved");
            var name = item.info.displayName.english;
            var amount = (int?)sent["amount"] ?? item.amount;
            if (amount < 1) throw new No("amount");
            if (amount < item.amount)
            {
                item.amount -= amount;
                item.MarkDirty();
            }
            else
            {
                amount = item.amount;
                item.RemoveFromContainer();
                item.Remove();
                ItemManager.DoRemoves();
            }
            return new { taken = amount, name };
        }

        private static object Empty(BasePlayer player, string part)
        {
            var parts = part == "all" ? new[] { "pack", "main", "belt", "wear" }.Where(one => one != "pack" || Pack(player) != null).ToArray() : new[] { part };
            var count = 0;
            foreach (var one in parts)
            {
                foreach (var item in Part(player, one).itemList.ToArray())
                {
                    item.RemoveFromContainer();
                    item.Remove();
                    count++;
                }
            }
            ItemManager.DoRemoves();
            return new { taken = count };
        }

        private static object Act(BasePlayer player, JObject sent)
        {
            var amount = Math.Max(0f, Math.Min(1000f, (float?)sent["amount"] ?? 0f));
            switch ((string)sent["do"])
            {
                case "heal":
                    Alive(player);
                    if (player.IsWounded()) player.StopWounded();
                    player.metabolism.bleeding.value = 0f;
                    player.metabolism.radiation_poison.value = 0f;
                    player.Heal(player.MaxHealth());
                    player.metabolism.SendChanges();
                    break;
                case "feed":
                    Alive(player).metabolism.calories.value = player.metabolism.calories.max;
                    player.metabolism.SendChanges();
                    break;
                case "water":
                    Alive(player).metabolism.hydration.value = player.metabolism.hydration.max;
                    player.metabolism.SendChanges();
                    break;
                case "hurt":
                    Alive(player).Hurt(amount);
                    break;
                case "kill":
                    // As the game's own command does it: the death counts, and nobody is only wounded by it.
                    Alive(player).Hurt(1000f, Rust.DamageType.Suicide, player, false);
                    if (!player.IsDead()) player.DieInstantly();
                    break;
                case "to":
                    ulong id;
                    ulong.TryParse((string)sent["to"], out id);
                    var other = BasePlayer.FindAwakeOrSleepingByID(id);
                    if (other == null || other == player) throw new No("other");
                    Move(Alive(player), other.transform.position);
                    break;
                case "place":
                    var half = World.Size / 2f;
                    var place = new Vector3((float?)sent["x"] ?? 0f, 0f, (float?)sent["z"] ?? 0f);
                    if (Math.Abs(place.x) > half || Math.Abs(place.z) > half) throw new No("outside");
                    // Without a height: on the ground, or on the water where the ground is below it.
                    place.y = sent["y"] != null && sent["y"].Type != JTokenType.Null ? Mathf.Clamp((float)sent["y"], -100f, 1000f) : Math.Max(TerrainMeta.HeightMap.GetHeight(place), TerrainMeta.WaterMap.GetHeight(place)) + 0.3f;
                    Move(Alive(player), place);
                    break;
                case "message":
                    if (!player.IsConnected) throw new No("away");
                    player.ChatMessage(((string)sent["text"] ?? "").Replace("<", "\u2039").Replace(">", "\u203a"));
                    break;
                case "mute":
                    player.SetPlayerFlag(BasePlayer.PlayerFlags.ChatMute, true);
                    break;
                case "unmute":
                    player.SetPlayerFlag(BasePlayer.PlayerFlags.ChatMute, false);
                    break;
                default:
                    throw new No("unknown");
            }
            return new { ok = true, body = Condition(player) };
        }

        private static void Move(BasePlayer player, Vector3 place)
        {
            // Out of a chair or a car first, or it would take them back.
            if (player.isMounted) player.EnsureDismounted();
            if (player.HasParent()) player.SetParent(null, true, true);
            player.Teleport(place);
        }

        #endregion
    }
}
