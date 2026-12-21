"""Live HTTP check for Per Package rates. Not part of the Pest suite: run it against a Fleetbase
stack that has a per_package rate (UUID below) with max_weight 50 kg, e.g.
  BASE=http://localhost:8000 TOKEN=<sanctum token> RATE=<rate uuid> python3 per_package_http_check.py
Exits non-zero when an assertion fails."""
import json, os, subprocess, sys, urllib.parse, urllib.request

BASE, TOKEN, RATE = os.environ["BASE"], os.environ["TOKEN"], os.environ["RATE"]
H = {"Authorization": "Bearer " + TOKEN, "Accept": "application/json", "Content-Type": "application/json"}
STD = {"name": "Box", "weight": "5", "weight_unit": "kg"}
BIG = {"name": "Heavy", "weight": "60", "weight_unit": "kg"}


def call(method, url, body=None):
    req = urllib.request.Request(BASE + url, data=None if body is None else json.dumps(body).encode(), headers=H, method=method)
    try:
        return 200, json.load(urllib.request.urlopen(req))
    except urllib.error.HTTPError as e:
        return e.code, json.load(e)


def place(name, lat, lng):
    return {"name": name, "street1": name, "city": "SG", "country": "SG", "location": {"type": "Point", "coordinates": [lng, lat]}}


def quote(ents, waypoints=0, service=RATE):
    p = [("pickup", "1.3521,103.8198"), ("dropoff", "1.2903,103.8519"), ("distance", "5000"), ("time", "600")]
    if service:
        p.append(("service", service))
    for i, e in enumerate(ents):
        p += [(f"entities[{i}][{k}]", v) for k, v in e.items()]
    for i in range(waypoints):
        p += [(f"waypoints[{i}][latitude]", "1.30"), (f"waypoints[{i}][longitude]", "103.85"), (f"waypoints[{i}][name]", "Stop")]
    return call("GET", "/v1/service-quotes?" + urllib.parse.urlencode(p))


def check(name, ok):
    print(("ok   " if ok else "FAIL ") + name)
    if not ok:
        check.failed = True
check.failed = False

c, q = quote([STD] * 3); check("3 packages = base fee only", c == 200 and q[0]["amount"] == q[0]["items"][0]["amount"])
c, q = quote([STD] * 4 + [BIG]); check("package over max weight is excluded and listed", c == 200 and any(i["code"] == "EXCLUDED_PACKAGE" for i in q[0]["items"]))
c, q = quote([BIG] * 2); check("quote rejected when every package is over max weight", c == 422)
c, q = quote([STD] * 2, waypoints=1); check("quote rejected for more than one drop-off", c == 422)
c, q = quote([BIG] * 2, service=None); check("all-services list omits the rate when all packages are over max weight", c == 200 and all(x["service_rate"] != RATE for x in q))

for form in ("top-level", "payload"):
    def order(ents, waypoints=False):
        route = {"pickup": place("A", 1.3521, 103.8198), "dropoff": place("B", 1.2903, 103.8519), "entities": ents}
        if waypoints:
            route["waypoints"] = [place("W", 1.30, 103.85)]
        body = {"type": "transport", "service_quote": quote([STD])[1][0]["id"], "dispatch": False}
        body.update({"payload": route} if form == "payload" else route)
        return call("POST", "/v1/orders", body)
    c, o = order([STD] * 4 + [BIG]); check(f"v1 {form}: over-weight package dropped, others kept", c == 200 and len(o["payload"]["entities"]) == 4 and o["meta"]["excluded_packages"][0]["package"] == 5)
    c, o = order([BIG] * 2); check(f"v1 {form}: order refused when all packages are over max weight", c == 422)
    c, o = order([STD] * 2, True); check(f"v1 {form}: order refused for more than one drop-off", c == 422)
sys.exit(1 if check.failed else 0)
