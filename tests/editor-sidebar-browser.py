"""
1.2 sidebar in a real block editor (Chrome via Playwright): tabs, preference, low-stimulus rules.

Usage: MWSEO_CI_ADMIN_PASSWORD=... python3 tests/editor-sidebar-browser.py http://127.0.0.1:8080 <post id> [shots dir]

Needs a throwaway WordPress served at that URL with Manny active (see tests/ci/editor-fixture.php).
Checks the acceptance criteria from the 1.2 scope that only a browser can show.
"""
import asyncio, os, shutil, sys
from playwright.async_api import async_playwright

BASE, POST = sys.argv[1].rstrip('/'), int(sys.argv[2])
SHOTS = sys.argv[3] if len(sys.argv) > 3 else ''
PASSWORD = os.environ['MWSEO_CI_ADMIN_PASSWORD']
TABS = ['Focus', 'Headings', 'Checks', 'Snippet', 'Advanced']
checks, failures = 0, []

def check(ok, label):
    global checks
    checks += 1
    if not ok:
        failures.append(label)
    print(('PASS ' if ok else 'FAIL ') + label, flush=True)

def chrome():
    for name in ('google-chrome', 'google-chrome-stable', 'chromium', 'chromium-browser'):
        if shutil.which(name):
            return shutil.which(name)
    return None

async def login(page):
    await page.goto(BASE + '/wp-login.php')
    await page.fill('#user_login', 'admin')
    await page.fill('#user_pass', PASSWORD)
    await page.click('#wp-submit')
    await page.wait_for_load_state('networkidle')

async def open_editor(page, open_sidebar=True):
    await page.goto(f'{BASE}/wp-admin/post.php?post={POST}&action=edit')
    await page.wait_for_selector('.editor-header, .edit-post-header', timeout=90000)
    await page.wait_for_timeout(2500)
    modal = page.locator('.components-modal__frame button[aria-label="Close"]')
    if await modal.count():
        await modal.first.click()
    if open_sidebar and not await page.locator('.mwseo-cmp').count():
        await page.locator('button[aria-label="Manny Wenas SEO"]').first.click()
    if open_sidebar:
        await page.wait_for_selector('.mwseo-cmp', timeout=30000)
        await page.wait_for_timeout(2500)

def tab(page, name):
    return page.locator('.mwseo-cmp__tabs [role="tab"]', has_text=name).first

async def shot(page, name):
    if SHOTS:
        await page.locator('.interface-complementary-area').first.screenshot(path=os.path.join(SHOTS, name + '.png'))

async def main():
    async with async_playwright() as p:
        exe = chrome()
        browser = await p.chromium.launch(executable_path=exe, args=['--no-sandbox']) if exe else await p.chromium.launch()
        page = await browser.new_page(viewport={'width': 1280, 'height': 900})
        errors = []
        page.on('pageerror', lambda e: errors.append(str(e)))
        page.on('console', lambda m: errors.append(m.text) if m.type == 'error' and 'mwseo' in m.text.lower() else None)
        await login(page)
        await open_editor(page)
        version = await page.evaluate("document.body.className.match(/branch-([0-9-]+)/) ? document.body.className.match(/branch-([0-9-]+)/)[1] : '?'")
        print('WordPress branch', version)

        # The sidebar does not open by itself; the icon is pinned.
        check(await page.locator('button[aria-label="Manny Wenas SEO"]').count() >= 1, 'Manny icon is pinned in the toolbar')

        # Overview on top, five tabs below on one line, W3C tab roles.
        check(await page.locator('.mwseo-cmp__overview .mwseo-cmp__ring').count() == 1, 'overview shows the score')
        check('2 H2 · 1 H3' in await page.locator('.mwseo-cmp__summary').inner_text(), 'overview counts H2 and H3')
        names = [t.strip() for t in await page.locator('.mwseo-cmp__tabs [role="tab"]').all_inner_texts()]
        check(names == TABS, 'tabs in order: ' + ', '.join(names))
        rows = await page.evaluate("new Set([...document.querySelectorAll('.mwseo-cmp__tabs [role=tab]')].map(t=>Math.round(t.getBoundingClientRect().top))).size")
        check(rows == 1, 'the five tabs fit on one line')
        aria = await page.evaluate("""(() => { const tabs=[...document.querySelectorAll('.mwseo-cmp__tabs [role=tablist] [role=tab]')];
            const panel=document.querySelector('.mwseo-cmp__tabs [role=tabpanel]');
            return tabs.length===5 && tabs.filter(t=>t.tabIndex===0).length===1 && tabs.every(t=>t.getAttribute('aria-controls')) && !!(panel && panel.getAttribute('aria-labelledby')); })()""")
        check(aria, 'tablist, tabs and tabpanel roles; one tab in the tab order')

        # Keyboard: arrow keys and End move between tabs.
        await tab(page, 'Focus').click()
        await page.keyboard.press('ArrowRight')
        check(await page.evaluate("document.activeElement.textContent") == 'Headings', 'ArrowRight moves to the next tab')
        await page.keyboard.press('End')
        check(await page.evaluate("document.activeElement.textContent") == 'Advanced', 'End moves to the last tab')

        # Switching tabs: no layout shift, unsaved input kept, post not dirty, preference saved.
        await tab(page, 'Focus').click()
        before = await page.evaluate("[...document.querySelectorAll('.mwseo-cmp__tabs [role=tab]')].map(t=>Math.round(t.getBoundingClientRect().left)).join()")
        await page.fill('#mwseo_related_0', 'Sinner final')
        dirty_with_input = await page.evaluate("wp.data.select('core/editor').isEditedPostDirty()")
        await page.evaluate("wp.data.dispatch('core/editor').savePost()")
        await page.wait_for_timeout(2500)
        for name in TABS[1:] + ['Focus']:
            await tab(page, name).click()
            await page.wait_for_timeout(250)
            await shot(page, 'tab-' + name.lower())
        after = await page.evaluate("[...document.querySelectorAll('.mwseo-cmp__tabs [role=tab]')].map(t=>Math.round(t.getBoundingClientRect().left)).join()")
        check(before == after, 'tabs do not move when the active tab changes')
        check(dirty_with_input, 'typing in a field is an edit of the post (control)')
        check(await page.input_value('#mwseo_related_0') == 'Sinner final', 'input survives switching through all tabs')
        check(not await page.evaluate("wp.data.select('core/editor').isEditedPostDirty()"), 'switching tabs does not mark the saved post as changed')
        await tab(page, 'Snippet').click()
        await page.wait_for_timeout(300)
        check(await page.evaluate("wp.data.select('core/preferences').get('mwseo','companionTab')") == 'snippet', 'the chosen tab is saved as a preference')

        # Field checks sit under their field; the Checks tab has the text checks.
        check(await page.locator('#mwseo_title').count() == 1 and await page.locator('.mwseo-cmp__checks--field').count() >= 1, 'Snippet tab: title field with its own check under it')
        check(await page.locator('.mwseo-cmp__snippet-title').inner_text() != '', 'Snippet tab: the preview shows a title')
        await tab(page, 'Checks').click()
        await page.wait_for_timeout(300)
        texts = ' '.join(await page.locator('.mwseo-cmp__checks li').all_inner_texts())
        check('SEO title' not in texts and 'meta description' not in texts and 'body text' in texts, 'Checks tab: text checks only')

        # "Go to" opens the right tab and focuses the field; only on request.
        await page.locator('.mwseo-cmp__go', has_text='Related keyphrases').first.click()
        await page.wait_for_timeout(600)
        check(await page.evaluate("document.activeElement.id") == 'mwseo_related_0', 'Go to: Related keyphrases opens Focus and focuses the field')

        # Low stimulus: no red, no counters on the icon, nothing changes while typing.
        reds = await page.evaluate("""(() => { const out=[]; document.querySelectorAll('.mwseo-cmp, .mwseo-cmp *').forEach(e=>{const c=getComputedStyle(e);
            [c.color,c.backgroundColor,c.borderTopColor].forEach(v=>{const m=v.match(/rgba?\\((\\d+), (\\d+), (\\d+)/); if(m && +m[1]>180 && +m[2]<90 && +m[3]<90) out.push(e.className+' '+v);});}); return out; })()""")
        check(not reds, 'no red in the sidebar' + (': ' + '; '.join(reds[:3]) if reds else ''))
        check(await page.locator('button[aria-label="Manny Wenas SEO"] .components-badge, button[aria-label="Manny Wenas SEO"] [class*="count"]').count() == 0, 'no badge or count on the toolbar icon')
        score_before = await page.locator('.mwseo-cmp__ring').inner_text()
        await tab(page, 'Focus').click()
        await page.fill('#mwseo_focus', 'Sinner')
        await page.wait_for_timeout(1000)
        check(await page.locator('.mwseo-cmp__ring').inner_text() == score_before, 'the score waits for a pause in typing (unchanged after 1 s)')
        await page.wait_for_timeout(3500)
        await page.fill('#mwseo_focus', 'Alcaraz Australian Open final')
        await page.wait_for_timeout(3000)

        # Distraction-free mode: Manny shows nothing.
        await page.evaluate("wp.data.dispatch('core/preferences').set('core','distractionFree',true); wp.data.dispatch('core/preferences').set('core/edit-post','distractionFree',true)")
        await page.wait_for_timeout(800)
        check(await page.locator('.mwseo-cmp').count() == 0, 'distraction-free mode: Manny shows nothing')
        await page.evaluate("wp.data.dispatch('core/preferences').set('core','distractionFree',false); wp.data.dispatch('core/preferences').set('core/edit-post','distractionFree',false)")
        await page.wait_for_timeout(500)
        await page.evaluate("wp.data.dispatch('core/editor').savePost()")
        await page.wait_for_timeout(1500)

        # Reload: the saved tab comes back (not the default); an unknown value falls back to Focus.
        await tab(page, 'Advanced').click()
        await page.wait_for_timeout(2500)  # The preference is saved to the user, debounced.
        await open_editor(page)
        selected = await page.locator('.mwseo-cmp__tabs [aria-selected="true"]').inner_text()
        check(selected.strip() == 'Advanced', 'after reload the last chosen tab (Advanced) is shown again')
        await page.evaluate("wp.data.dispatch('core/preferences').set('mwseo','companionTab','nonsense')")
        await page.wait_for_timeout(1500)
        await open_editor(page)
        check((await page.locator('.mwseo-cmp__tabs [aria-selected="true"]').inner_text()).strip() == 'Focus', 'an unknown saved tab falls back to Focus')
        check(not errors, 'no script errors' + (': ' + ' | '.join(errors[:3]) if errors else ''))
        await page.close()

        # 600 px high: the overview scrolls along; a focused field stays in view.
        page = await browser.new_page(viewport={'width': 1280, 'height': 600})
        await login(page)
        await open_editor(page)
        check(await page.evaluate("getComputedStyle(document.querySelector('.mwseo-cmp__overview')).position") == 'static', '600 px: overview is not sticky')
        await tab(page, 'Snippet').click()
        await page.focus('#mwseo_desc')
        await page.wait_for_timeout(300)
        check(await page.evaluate("(() => { const r=document.activeElement.getBoundingClientRect(); return r.top>=0 && r.bottom<=innerHeight; })()"), '600 px: the focused description field is fully visible')
        await page.close()

        # 200% zoom: keyboard focus stays visible.
        ctx = await browser.new_context(viewport={'width': 640, 'height': 450}, device_scale_factor=2)
        page = await ctx.new_page()
        await login(page)
        await open_editor(page)
        await tab(page, 'Focus').focus()
        await page.keyboard.press('Tab')
        await page.wait_for_timeout(300)
        check(await page.evaluate("(() => { const e=document.activeElement; const r=e.getBoundingClientRect(); const c=getComputedStyle(e); return r.top>=0 && r.bottom<=innerHeight && (c.outlineStyle!=='none' || c.boxShadow!=='none'); })()"), '200% zoom: the next field after the tabs is visible and shows focus')
        await browser.close()
    print(f'{checks} checks, {len(failures)} failures', flush=True)
    sys.exit(1 if failures else 0)

asyncio.run(main())
