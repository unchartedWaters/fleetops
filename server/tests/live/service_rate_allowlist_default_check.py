"""Live check of the service rate allow-list order and default (see service_rate_allowlist_http_check.py for the stack it needs)."""
import os
exec(open(os.path.join(os.path.dirname(__file__),'service_rate_allowlist_http_check.py')).read().split('fails=[]')[0])
import time, sys
fails=[]
def check(n,ok,extra=""):
    print(("ok   " if ok else "FAIL ")+n,"" if ok else extra)
    if not ok: fails.append(n)
rs=[call("POST","/int/v1/service-rates",{"service_rate":{"service_name":"D"+n,"service_type":"transport","rate_calculation_method":"per_meter","per_meter_unit":"km","per_meter_flat_rate_fee":100,"base_fee":500,"currency":"USD"}})[1]["service_rate"] for n in "123"]
c,r=call("POST","/int/v1/contacts",{"contact":{"name":"dflt","type":"customer","email":"d%d@example.com"%time.time_ns()}}); cu=r["contact"]
u=[x["uuid"] for x in rs]
def put(l): return call("PUT",f"/int/v1/contacts/{cu['uuid']}/service-rates",{"service_rates":l})
def dflt(c_=None): return call("GET","/int/v1/service-rates/default-for-customer"+("?customer="+c_ if c_ else ""))
c,r=put([u[2],u[0]]); check("set ordered",c==200 and r["service_rates"]==[u[2],u[0]],str(r))
c,r=call("GET",f"/int/v1/contacts/{cu['uuid']}/service-rates"); check("get keeps order",r["service_rates"]==[u[2],u[0]],str(r))
c,r=dflt(cu["uuid"]); check("default = first",c==200 and r["service_rate"]==u[2],str(r))
c,r=dflt(cu["public_id"]); check("default by public id",r["service_rate"]==u[2],str(r))
put([u[0],u[2]]); c,r=dflt(cu["uuid"]); check("reorder changes default",r["service_rate"]==u[0],str(r))
put([]); c,r=dflt(cu["uuid"]); check("empty list: no default",c==200 and r["service_rate"] is None,str(r))
c,r=dflt(); check("no customer: no default",c==200 and r["service_rate"] is None,str(r))
c,r=put([u[0],u[0]]); check("duplicates collapse",c==200 and len(r["service_rates"])==1,str(r))
sys.exit(1 if fails else 0)
