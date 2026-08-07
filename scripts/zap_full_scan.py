#!/usr/bin/env python3
"""
Automated OWASP ZAP full scan via the ZAP REST API.

Runs against a local target (default: http://localhost:8081):
  1. Seed request (so ZAP knows the site)
  2. Traditional Spider
  3. AJAX Spider (JS-heavy apps)
  4. Wait for Passive Scan queue to drain
  5. Active Scan (all enabled rules in the chosen policy)
  6. Export HTML / JSON / XML reports + alert summary

Prerequisites
-------------
1. OWASP ZAP running with API enabled, e.g.:

   # GUI
   zap.sh -config api.key=changeme

   # Daemon (headless)
   zap.sh -daemon -host 0.0.0.0 -port 8080 \\
     -config api.key=changeme \\
     -config api.addrs.addr.name=.* \\
     -config api.addrs.addr.regex=true

2. Python package:
   pip install python-owasp-zap-v2.4

3. Target app reachable at TARGET_URL (default http://localhost:8081).

Usage
-----
  export ZAP_API_KEY=changeme
  python scripts/zap_full_scan.py

  # Or override settings:
  ZAP_PROXY=http://127.0.0.1:8080 TARGET_URL=http://localhost:8081 \\
    python scripts/zap_full_scan.py --report-dir ./zap-reports
"""

from __future__ import annotations

import argparse
import json
import os
import sys
import time
from datetime import datetime, timezone
from pathlib import Path
from pprint import pprint
from typing import Any
from urllib.parse import urlparse

try:
    from zapv2 import ZAPv2
except ImportError:
    print(
        "Missing dependency: pip install python-owasp-zap-v2.4",
        file=sys.stderr,
    )
    sys.exit(1)


# ---------------------------------------------------------------------------
# Defaults (override with env / CLI)
# ---------------------------------------------------------------------------
DEFAULT_TARGET = os.getenv("TARGET_URL", "http://localhost:8081")
DEFAULT_ZAP_PROXY = os.getenv("ZAP_PROXY", "http://127.0.0.1:8080")
DEFAULT_API_KEY = os.getenv("ZAP_API_KEY", "changeme")
DEFAULT_REPORT_DIR = os.getenv("ZAP_REPORT_DIR", "./zap-reports")
POLL_SPIDER_SEC = 2
POLL_AJAX_SEC = 5
POLL_ASCAN_SEC = 5
POLL_PSCAN_SEC = 2


def log(msg: str) -> None:
    ts = datetime.now(timezone.utc).strftime("%H:%M:%S")
    print(f"[{ts}] {msg}", flush=True)


def wait_until(
    label: str,
    progress_fn,
    *,
    done_when: int | str = 100,
    poll_sec: float = 2,
) -> None:
    """Poll a ZAP status helper until it reports completion."""
    while True:
        raw = progress_fn()
        # Some endpoints return int-like strings; ajaxspider returns "running"/"stopped"
        if isinstance(done_when, str):
            status = str(raw)
            log(f"{label}: {status}")
            if status.lower() == done_when.lower():
                break
        else:
            pct = int(raw)
            log(f"{label}: {pct}%")
            if pct >= done_when:
                break
        time.sleep(poll_sec)


def connect_zap(api_key: str, proxy: str) -> ZAPv2:
    proxies = {"http": proxy, "https": proxy}
    zap = ZAPv2(apikey=api_key, proxies=proxies)
    version = zap.core.version
    log(f"Connected to ZAP {version} via {proxy}")
    return zap


def include_in_scope(zap: ZAPv2, target: str) -> None:
    """Ensure the target host is in scope for spider / ascan."""
    parsed = urlparse(target)
    host = parsed.hostname or "localhost"
    # Match the whole site under this origin
    regex = f"^{parsed.scheme}://{host}(:[0-9]+)?/.*"
    context = "Default Context"
    try:
        contexts = zap.context.context_list or []
        if context not in contexts:
            zap.context.new_context(context)
        zap.context.include_in_context(context, regex)
    except Exception as exc:
        log(f"Scope warning (continuing): {exc}")


def seed_target(zap: ZAPv2, target: str) -> None:
    log(f"Seeding target {target}")
    zap.urlopen(target)
    time.sleep(2)


def run_spider(zap: ZAPv2, target: str, max_children: int | None) -> None:
    log(f"Starting traditional Spider on {target}")
    kwargs: dict[str, Any] = {"url": target, "recurse": True}
    if max_children is not None:
        kwargs["maxchildren"] = max_children
    scan_id = zap.spider.scan(**kwargs)
    time.sleep(POLL_SPIDER_SEC)
    wait_until(
        "Spider",
        lambda: zap.spider.status(scan_id),
        poll_sec=POLL_SPIDER_SEC,
    )
    log("Traditional Spider completed")


def run_ajax_spider(zap: ZAPv2, target: str, max_duration_min: int) -> None:
    log(f"Starting AJAX Spider on {target} (maxDuration={max_duration_min}m)")
    try:
        zap.ajaxSpider.set_option_max_duration(str(max_duration_min))
    except Exception as exc:
        log(f"Could not set AJAX max duration: {exc}")

    zap.ajaxSpider.scan(target)
    time.sleep(POLL_AJAX_SEC)
    wait_until(
        "AJAX Spider",
        lambda: zap.ajaxSpider.status,
        done_when="stopped",
        poll_sec=POLL_AJAX_SEC,
    )
    log(f"AJAX Spider completed — results: {zap.ajaxSpider.number_of_results}")


def wait_passive_scan(zap: ZAPv2) -> None:
    log("Waiting for Passive Scan queue to drain")
    while True:
        remaining = int(zap.pscan.records_to_scan)
        log(f"Passive Scan queue: {remaining} record(s)")
        if remaining <= 0:
            break
        time.sleep(POLL_PSCAN_SEC)
    log("Passive Scan completed")


def enable_all_ascan_rules(zap: ZAPv2, policy: str | None) -> None:
    """Enable every Active Scan rule (attack strength High, threshold Medium)."""
    log("Enabling all Active Scan rules")
    # Enable all scanners in the (default or named) policy
    try:
        if policy:
            zap.ascan.enable_all_scanners(scanpolicyname=policy)
        else:
            zap.ascan.enable_all_scanners()
    except Exception as exc:
        log(f"enable_all_scanners warning: {exc}")

    try:
        scanners = zap.ascan.scanners(scanpolicyname=policy) if policy else zap.ascan.scanners()
        for scanner in scanners:
            sid = scanner.get("id")
            if not sid:
                continue
            try:
                if policy:
                    zap.ascan.set_scanner_attack_strength(sid, "High", scanpolicyname=policy)
                    zap.ascan.set_scanner_alert_threshold(sid, "Medium", scanpolicyname=policy)
                else:
                    zap.ascan.set_scanner_attack_strength(sid, "High")
                    zap.ascan.set_scanner_alert_threshold(sid, "Medium")
            except Exception:
                pass
        log(f"Configured {len(scanners)} Active Scan rule(s)")
    except Exception as exc:
        log(f"Could not enumerate scanners: {exc}")


def run_active_scan(zap: ZAPv2, target: str, policy: str | None) -> None:
    log(f"Starting Active Scan on {target}")
    kwargs: dict[str, Any] = {"url": target, "recurse": True}
    if policy:
        kwargs["scanpolicyname"] = policy
    scan_id = zap.ascan.scan(**kwargs)
    time.sleep(POLL_ASCAN_SEC)
    wait_until(
        "Active Scan",
        lambda: zap.ascan.status(scan_id),
        poll_sec=POLL_ASCAN_SEC,
    )
    log("Active Scan completed")


def summarize_alerts(zap: ZAPv2, target: str) -> dict[str, int]:
    alerts = zap.core.alerts(baseurl=target)
    counts: dict[str, int] = {"High": 0, "Medium": 0, "Low": 0, "Informational": 0}
    for alert in alerts:
        risk = alert.get("risk", "Informational")
        counts[risk] = counts.get(risk, 0) + 1
    return counts


def write_reports(zap: ZAPv2, report_dir: Path, target: str) -> Path:
    report_dir.mkdir(parents=True, exist_ok=True)
    stamp = datetime.now(timezone.utc).strftime("%Y%m%dT%H%M%SZ")
    host = urlparse(target).hostname or "target"
    base = report_dir / f"zap-{host}-{stamp}"

    html_path = base.with_suffix(".html")
    json_path = base.with_suffix(".json")
    xml_path = base.with_suffix(".xml")
    md_path = base.with_suffix(".md")

    html_path.write_text(zap.core.htmlreport(), encoding="utf-8")
    xml_path.write_text(zap.core.xmlreport(), encoding="utf-8")

    alerts = zap.core.alerts(baseurl=target)
    json_path.write_text(json.dumps(alerts, indent=2, ensure_ascii=False), encoding="utf-8")

    counts = summarize_alerts(zap, target)
    lines = [
        f"# ZAP Report — {target}",
        f"",
        f"Generated (UTC): {stamp}",
        f"Hosts: {', '.join(zap.core.hosts)}",
        f"",
        f"## Alert counts",
        f"",
        f"| Risk | Count |",
        f"| --- | ---: |",
        f"| High | {counts.get('High', 0)} |",
        f"| Medium | {counts.get('Medium', 0)} |",
        f"| Low | {counts.get('Low', 0)} |",
        f"| Informational | {counts.get('Informational', 0)} |",
        f"",
        f"Full HTML: `{html_path}`",
        f"Full JSON: `{json_path}`",
    ]
    md_path.write_text("\n".join(lines) + "\n", encoding="utf-8")

    log(f"Reports written under {report_dir}")
    log(f"  HTML : {html_path}")
    log(f"  JSON : {json_path}")
    log(f"  XML  : {xml_path}")
    log(f"  Summary: {md_path}")
    return html_path


def parse_args() -> argparse.Namespace:
    p = argparse.ArgumentParser(description="Full automated ZAP scan via API")
    p.add_argument("--target", default=DEFAULT_TARGET, help="URL to scan")
    p.add_argument("--zap-proxy", default=DEFAULT_ZAP_PROXY, help="ZAP proxy base URL")
    p.add_argument("--api-key", default=DEFAULT_API_KEY, help="ZAP API key")
    p.add_argument("--report-dir", default=DEFAULT_REPORT_DIR, help="Output directory")
    p.add_argument(
        "--no-ajax",
        action="store_true",
        help="Skip AJAX Spider (enabled by default)",
    )
    p.add_argument("--ajax-max-minutes", type=int, default=10, help="AJAX Spider max duration")
    p.add_argument("--max-children", type=int, default=None, help="Spider max children per node")
    p.add_argument("--policy", default=None, help="Active Scan policy name (default policy if omitted)")
    p.add_argument("--skip-active", action="store_true", help="Spider + passive only (no attacks)")
    p.add_argument("--print-alerts", action="store_true", help="Pretty-print all alerts to stdout")
    return p.parse_args()


def main() -> int:
    args = parse_args()
    run_ajax = not args.no_ajax

    log(f"Target : {args.target}")
    log(f"ZAP    : {args.zap_proxy}")

    try:
        zap = connect_zap(args.api_key, args.zap_proxy)
    except Exception as exc:
        log(f"Failed to connect to ZAP API: {exc}")
        log("Is ZAP running with the API enabled on the configured proxy port?")
        return 1

    # Fresh session optional — comment out if you want to keep prior history
    try:
        zap.core.new_session(name=f"scan-{int(time.time())}", overwrite=True)
    except Exception as exc:
        log(f"new_session warning: {exc}")

    include_in_scope(zap, args.target)
    seed_target(zap, args.target)

    run_spider(zap, args.target, args.max_children)

    if run_ajax:
        try:
            run_ajax_spider(zap, args.target, args.ajax_max_minutes)
        except Exception as exc:
            log(f"AJAX Spider failed (is the add-on installed?): {exc}")

    wait_passive_scan(zap)

    if not args.skip_active:
        enable_all_ascan_rules(zap, args.policy)
        run_active_scan(zap, args.target, args.policy)
        wait_passive_scan(zap)
    else:
        log("Skipping Active Scan (--skip-active)")

    counts = summarize_alerts(zap, args.target)
    log(
        "Alerts — "
        f"High={counts.get('High', 0)}, "
        f"Medium={counts.get('Medium', 0)}, "
        f"Low={counts.get('Low', 0)}, "
        f"Info={counts.get('Informational', 0)}"
    )

    write_reports(zap, Path(args.report_dir), args.target)

    if args.print_alerts:
        pprint(zap.core.alerts(baseurl=args.target))

    # Non-zero exit if High findings (useful in CI)
    if counts.get("High", 0) > 0:
        log("Finished with HIGH severity findings")
        return 2

    log("Finished successfully")
    return 0


if __name__ == "__main__":
    sys.exit(main())
