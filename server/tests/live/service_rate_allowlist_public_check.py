"""Public /v1 half of the allow-list live check; run after service_rate_allowlist_http_check.py (it reuses that file login helper)."""
import json,urllib.request,urllib.parse,sys
exec(open(__import__('os').path.join(__import__('os').path.dirname(__file__),'service_rate_allowlist_http_check.py')).read().split("fails=[]")[0])
fails=[]
def check(n,ok,extra=""):
    print(("ok   " if ok else "FAIL ")+n,"" if ok else extra)
    if not ok: fails.append(n)
def mk(n,fee):
    c,r=call("POST","/int/v1/service-rates",{"service_rate":{"service_name":n,"service_type":"transport","rate_calculation_method":"per_meter","per_meter_unit":"km","per_meter_flat_rate_fee":fee,"base_fee":500,"currency":"USD"}}); return r["service_rate"]
A,C=mk("PA",100),mk("PC",300)
c,r=call("POST","/int/v1/contacts",{"contact":{"name":"pl","type":"customer","email":"pl%d@example.com"%__import__("time").time_ns()}}); cu=r["contact"]
call("PUT",f"/int/v1/contacts/{cu['uuid']}/service-rates",{"service_rates":[A["uuid"]]})
def q(customer,service):
    p=[("pickup","1.3521,103.8198"),("dropoff","1.2903,103.8519"),("distance","5000"),("time","600"),("service",service)]
    if customer: p.append(("customer",customer))
    return call("GET","/v1/service-quotes?"+urllib.parse.urlencode(p))
c,r=q(cu["public_id"],A["public_id"]); qas=[x for x in r if x.get("service_rate")==A["public_id"]] if c==200 else []; check("v1 quote: allowed rate A offered",len(qas)==1,str((c,r))[:200]); qa=qas[0]["id"] if qas else None
c,r=q(cu["public_id"],C["public_id"]); check("v1 quote: blocked rate C not returned",c!=200 or all(x.get("service_rate")!=C["public_id"] for x in r),str((c,r))[:300])
c,r=q(None,C["public_id"]); qcs=[x for x in r if x.get("service_rate")==C["public_id"]] if c==200 else []; check("v1 quote: no customer, rate C offered",len(qcs)==1,str((c,r))[:400]); qc=qcs[0]["id"] if qcs else None
def order(quote):
    return call("POST","/v1/orders",{"type":"transport","customer":cu["public_id"],"service_quote":quote,"dispatch":False,"pickup":{"name":"A","street1":"A","city":"SG","country":"SG","location":{"type":"Point","coordinates":[103.8198,1.3521]}},"dropoff":{"name":"B","street1":"B","city":"SG","country":"SG","location":{"type":"Point","coordinates":[103.8519,1.2903]}}})
c,o=order(qc); check("v1 order: limited customer + quote of C refused",c==422,str((c,o))[:300])
c,o=order(qa); check("v1 order: limited customer + quote of A accepted",c==200,str((c,o))[:300])
sys.exit(1 if fails else 0)
