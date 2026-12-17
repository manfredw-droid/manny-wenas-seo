"""
1.2 sidebar in a real block editor (Chrome via Playwright): tabs, preference, low-stimulus rules,
and the snippet preview against the tags the site really prints.

Usage: MWSEO_CI_ADMIN_PASSWORD=... python3 tests/editor-sidebar-browser.py http://127.0.0.1:8080 <the five values tests/ci/editor-fixture.php prints> [shots dir]

Needs a throwaway WordPress served at that URL with Manny active (see tests/ci/editor-fixture.php).
Each check states what it proves; where a check could pass without the behaviour, a control check
next to it shows the behaviour is really there.
"""
import asyncio, os, re, shutil, sys
from playwright.async_api import async_playwright

BASE = sys.argv[1].rstrip('/')
POST, PLAIN, PUBLISHED, PAGE, PRIVATE, CONTRIB_POST = (int(v) for v in sys.argv[2:8])
TAKEN = sys.argv[8]
SHOTS = sys.argv[9] if len(sys.argv) > 9 else ''
PASSWORD = os.environ['MWSEO_CI_ADMIN_PASSWORD']
TABS = ['Focus', 'Headings', 'Checks', 'Snippet', 'Advanced']
PAUSE = 2000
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

async def login(page, user='admin'):
    await page.goto(BASE + '/wp-login.php')
    await page.fill('#user_login', user)
    await page.fill('#user_pass', PASSWORD)
    await page.click('#wp-submit')
    await page.wait_for_load_state('networkidle')

async def load_editor(page, post=POST):
    await page.goto(f'{BASE}/wp-admin/post.php?post={post}&action=edit')
    await page.wait_for_selector('.editor-header, .edit-post-header', timeout=90000)
    await page.wait_for_timeout(2500)
    modal = page.locator('.components-modal__frame button[aria-label="Close"]')
    if await modal.count():
        await modal.first.click()

async def open_sidebar(page):
    if not await page.locator('.mwseo-cmp').count():
        await page.locator('button[aria-label="Manny Wenas SEO"]').first.click()
    await page.wait_for_selector('.mwseo-cmp', timeout=30000)
    await page.wait_for_timeout(PAUSE + 1500)

def tab(page, name):
    return page.locator('.mwseo-cmp__tabs [role="tab"]', has_text=name).first

async def tab_boxes(page):
    return await page.evaluate("[...document.querySelectorAll('.mwseo-cmp__tabs [role=tab]')].map(t=>{const r=t.getBoundingClientRect(); return [Math.round(r.left),Math.round(r.top)];}).join(';')")

async def shot(page, name):
    if SHOTS:
        await page.locator('.interface-complementary-area').first.screenshot(path=os.path.join(SHOTS, name + '.png'))

# WCAG 2.4.11 (AA): a focused control may not be entirely hidden. Checked strictly: its first line is
# inside the sidebar's visible area and nothing (such as the sticky overview) lies on top of it there.
FOCUS_VISIBLE = """(() => { const e=document.activeElement; const r=e.getBoundingClientRect();
    let sc=e.parentElement; while (sc && sc!==document.body && !(/auto|scroll/.test(getComputedStyle(sc).overflowY) && sc.scrollHeight>sc.clientHeight)) sc=sc.parentElement;
    const box=(sc && sc!==document.body ? sc : document.documentElement).getBoundingClientRect();
    const top=Math.max(0, box.top), bottom=Math.min(innerHeight, box.bottom);
    if (r.width===0 || r.top<top || r.top+12>bottom) return 'first line not in view (top ' + Math.round(r.top) + ', view ' + Math.round(top) + '-' + Math.round(bottom) + ')';
    const hit=document.elementFromPoint(r.left+Math.min(10,r.width/2), r.top+Math.min(6,r.height/2));
    return (hit===e || e.contains(hit)) ? 'ok' : 'covered by ' + (hit ? hit.className : 'nothing'); })()"""

async def main():
    async with async_playwright() as p:
        exe = chrome()
        browser = await p.chromium.launch(executable_path=exe, args=['--no-sandbox']) if exe else await p.chromium.launch()
        ctx = await browser.new_context(viewport={'width': 1280, 'height': 900})
        page = await ctx.new_page()
        errors = []
        page.on('pageerror', lambda e: errors.append(str(e)))
        page.on('console', lambda m: errors.append(m.text) if m.type == 'error' and 'mwseo' in m.text.lower() else None)
        await login(page)
        await load_editor(page)
        branch = await page.evaluate("(document.body.className.match(/branch-([0-9-]+)/)||[,'?'])[1]")
        print('WordPress branch', branch, flush=True)

        # Not opened by itself (fresh preferences from the fixture); the icon is pinned.
        icon = page.locator('button[aria-label="Manny Wenas SEO"]').first
        check(await icon.count() == 1, 'Manny icon is pinned in the toolbar')
        check(await page.locator('.mwseo-cmp').count() == 0 and await icon.get_attribute('aria-expanded') != 'true', 'the sidebar is closed on a first visit')
        await open_sidebar(page)

        # Overview and tab roles, with resolving ARIA references.
        check('2 H2 · 1 H3' in await page.locator('.mwseo-cmp__summary').inner_text(), 'overview counts H2 and H3')
        head = page.locator('.mwseo-cmp__head')
        check(await head.get_attribute('aria-live') == 'polite' and await head.get_attribute('aria-atomic') == 'true'
              and await head.locator('.mwseo-cmp__ring').count() == 1 and await head.locator('.mwseo-cmp__verdict').count() == 1,
              'score and verdict sit in one polite live region that is announced whole')
        names = [t.strip() for t in await page.locator('.mwseo-cmp__tabs [role="tab"]').all_inner_texts()]
        check(names == TABS, 'tabs in order: ' + ', '.join(names))
        rows = await page.evaluate("new Set([...document.querySelectorAll('.mwseo-cmp__tabs [role=tab]')].map(t=>Math.round(t.getBoundingClientRect().top))).size")
        check(rows == 1, 'the five tabs fit on one line')
        ARIA = """(() => { const sel=document.querySelector('.mwseo-cmp__tabs [role=tab][aria-selected=true]'); const panel=document.querySelector('.mwseo-cmp__tabs [role=tabpanel]');
            const tabs=[...document.querySelectorAll('.mwseo-cmp__tabs [role=tablist] [role=tab]')];
            return !!sel && !!panel && sel.getAttribute('aria-controls')===panel.id && panel.getAttribute('aria-labelledby')===sel.id
              && tabs.filter(t=>t.tabIndex===0).length===1 && sel.tabIndex===0 ? sel.textContent : 'broken'; })()"""
        await tab(page, 'Focus').click()
        check(await page.evaluate(ARIA) == 'Focus', 'selected tab and its panel reference each other; one tab stop')
        await page.keyboard.press('ArrowRight')
        await page.wait_for_timeout(200)
        check(await page.evaluate("document.activeElement.textContent") == 'Headings' and await page.evaluate(ARIA) == 'Headings', 'ArrowRight moves to Headings and shows its panel')
        check(await page.locator('.mwseo-cmp__headings').count() == 1, 'the Headings panel content is shown')
        await page.keyboard.press('End')
        await page.wait_for_timeout(200)
        check(await page.evaluate(ARIA) == 'Advanced', 'End moves to Advanced and shows its panel')

        # Unsaved input survives every tab switch; the tabs never move (checked at every step, x and y).
        await tab(page, 'Focus').click()
        start = await tab_boxes(page)
        await page.fill('#mwseo_related_0', 'Sinner final')
        check(await page.evaluate("wp.data.select('core/editor').isEditedPostDirty()"), 'typing in a field is an unsaved edit (control)')
        moved = []
        for name in TABS[1:] + ['Focus']:
            await tab(page, name).click()
            await page.wait_for_timeout(250)
            if await tab_boxes(page) != start:
                moved.append(name)
            await shot(page, 'tab-' + name.lower())
        check(not moved, 'the tabs keep their place on every switch' + (': moved at ' + ', '.join(moved) if moved else ''))
        check(await page.input_value('#mwseo_related_0') == 'Sinner final' and await page.evaluate("wp.data.select('core/editor').isEditedPostDirty()"), 'unsaved input survives switching through all tabs (still unsaved)')
        await page.evaluate("wp.data.dispatch('core/editor').savePost()")
        await page.wait_for_function("!wp.data.select('core/editor').isSavingPost() && !wp.data.select('core/editor').isEditedPostDirty()", timeout=30000)
        for name in TABS:
            await tab(page, name).click()
            await page.wait_for_timeout(150)
        check(not await page.evaluate("wp.data.select('core/editor').isEditedPostDirty()"), 'switching tabs does not mark the saved post as changed')
        await tab(page, 'Snippet').click()
        await page.wait_for_timeout(300)
        check(await page.evaluate("wp.data.select('core/preferences').get('mwseo','companionTab')") == 'snippet', 'the chosen tab is saved as a preference')

        # Field checks directly under their field; text checks only in Checks.
        under = await page.evaluate("""(() => { const f=document.getElementById('mwseo_title'); const box=f && f.closest('.components-base-control');
            const next=box && box.nextElementSibling; return next && next.matches('.mwseo-cmp__checks--field') ? next.textContent : ''; })()""")
        check('SEO title' in under, 'the SEO title check is the element right under the SEO title field')
        await tab(page, 'Checks').click()
        await page.wait_for_timeout(300)
        texts = ' '.join(await page.locator('.mwseo-cmp__checks li').all_inner_texts())
        check('SEO title' not in texts and 'meta description' not in texts and 'body text' in texts, 'Checks tab: text checks only')

        # Go to: opens the right tab and focuses the field.
        await page.locator('.mwseo-cmp__go', has_text='Related keyphrases').first.click()
        await page.wait_for_timeout(600)
        check(await page.evaluate("document.activeElement.id") == 'mwseo_related_0' and await page.evaluate(ARIA) == 'Focus', 'Go to: Related keyphrases opens Focus and focuses the field')

        # The snippet preview equals what the site prints, also from unsaved values.
        await tab(page, 'Snippet').click()
        await page.fill('#mwseo_title', '%%title%% (final report) %%sep%% %%sitename%%')
        await page.fill('#mwseo_desc', '')
        await page.wait_for_timeout(PAUSE + 2500)
        pv_title = (await page.locator('.mwseo-cmp__snippet-title').inner_text()).strip()
        pv_desc = (await page.locator('.mwseo-cmp__snippet-desc').inner_text()).strip()
        check('(final report)' in pv_title and '%%' not in pv_title, 'preview follows the unsaved SEO title, variables filled: ' + pv_title)
        await page.evaluate("wp.data.dispatch('core/editor').savePost()")
        await page.wait_for_function("!wp.data.select('core/editor').isSavingPost() && !wp.data.select('core/editor').isEditedPostDirty()", timeout=30000)
        front = await ctx.new_page()
        await front.goto(f'{BASE}/?p={POST}&preview=true')
        real_title = await front.evaluate('document.title')
        real_desc = await front.evaluate("(document.querySelector('meta[name=description]')||{}).content || ''")
        await front.close()
        check(pv_title == real_title.strip(), f'preview title equals the printed <title> ({real_title!r})')
        check(pv_desc == real_desc.strip(), f'preview description equals the printed meta description ({real_desc[:50]!r}…)')

        # The slug field (Snippet tab). It must behave like WordPress's own URL panel: one value in the editor
        # store, shown decoded, cleaned on leaving only after a change, never writing on its own.
        STORE_SLUG = "wp.data.select('core/editor').getEditedPostAttribute('slug')"
        SLUG_EDITS = "(window.__slugEdits || []).length"
        async def count_slug_edits():
            # Record every editPost() that carries a slug, from now on.
            await page.evaluate("""(() => { const d=wp.data.dispatch('core/editor'); if (d.__mwWrapped) { window.__slugEdits=[]; return; }
                const orig=d.editPost; window.__slugEdits=[]; d.editPost=function(edits, opts){ if (edits && 'slug' in edits) window.__slugEdits.push(edits.slug); return orig.call(this, edits, opts); }; d.__mwWrapped=true; })()""")
        async def slug_checks_text():
            return await page.evaluate("""(() => { const f=document.getElementById('mwseo_slug'); const box=f && f.closest('.components-base-control');
                const next=box && box.nextElementSibling; return next && next.matches('.mwseo-cmp__checks--field') ? next.textContent : ''; })()""")

        # A draft without a slug: empty field (strictly), WordPress's title-based guess only as placeholder,
        # and the checks say "not available"; opening, focusing and leaving without typing write nothing.
        await count_slug_edits()
        await tab(page, 'Snippet').click()
        await page.wait_for_timeout(300)
        check(await page.evaluate(STORE_SLUG) == '' and await page.input_value('#mwseo_slug') == '', 'a draft without a slug: the field is empty')
        check(await page.get_attribute('#mwseo_slug', 'placeholder') == 'alcaraz-beats-sinner-for-second-australian-open-title', 'the title-based guess is only a placeholder')
        check('not available' in (await slug_checks_text()), 'and the slug checks right under it say the slug is not available yet')
        await page.locator('#mwseo_slug').focus()
        await page.locator('#mwseo_title').focus()
        check(await page.evaluate(SLUG_EDITS) == 0 and not await page.evaluate("wp.data.select('core/editor').isEditedPostDirty()"), 'mounting, focusing and leaving without typing dispatch no slug edit at all')

        # Typing writes the store; leaving cleans like WordPress.
        await page.fill('#mwseo_slug', 'Alcaraz Wins AO 2027!')
        check(await page.evaluate(STORE_SLUG) == 'Alcaraz Wins AO 2027!' and await page.evaluate("wp.data.select('core/editor').isEditedPostDirty()"), 'typing writes WordPress\'s own slug (unsaved edit)')
        await page.locator('#mwseo_title').focus()
        await page.wait_for_timeout(200)
        check(await page.evaluate(STORE_SLUG) == 'alcaraz-wins-ao-2027' and await page.input_value('#mwseo_slug') == 'alcaraz-wins-ao-2027', 'leaving the field cleans the slug as WordPress does')
        await page.wait_for_timeout(PAUSE + 2500)
        after = await slug_checks_text()
        check('not available' not in after and 'slug' in after.lower(), 'after the pause the checks under the field judge the new slug: ' + after[:60])

        # A newer value from elsewhere (another control, a save) while the field has focus: shown at once and
        # left exactly as it is on leaving, even though cleaning would change it (capitals, space, emoji).
        await page.locator('#mwseo_slug').focus()
        await page.keyboard.type('x')
        await count_slug_edits()
        await page.evaluate("wp.data.dispatch('core/editor').editPost({ slug: 'Set Elsewhere 🎾' })")
        await page.wait_for_timeout(100)
        check(await page.input_value('#mwseo_slug') == 'Set Elsewhere 🎾', 'a change made elsewhere shows in the field at once, also while it has focus')
        await page.locator('#mwseo_title').focus()
        await page.wait_for_timeout(200)
        check(await page.evaluate(STORE_SLUG) == 'Set Elsewhere 🎾' and await page.evaluate(SLUG_EDITS) == 1,
              'leaving the field does not touch a value that came from elsewhere (only that one edit recorded)')
        # Pasted URL escapes: shown decoded, and cleaned on leaving like any other typing.
        await page.locator('#mwseo_slug').fill('')
        await page.locator('#mwseo_slug').focus()
        await page.keyboard.insert_text('Final%20Recap')
        await page.wait_for_timeout(100)
        shown = await page.input_value('#mwseo_slug')
        await page.locator('#mwseo_title').focus()
        await page.wait_for_timeout(200)
        check(shown == 'Final Recap' and await page.evaluate(STORE_SLUG) == 'final-recap', f'pasted Final%20Recap: shown as {shown!r}, cleaned on leaving to final-recap')
        # Typed, replaced elsewhere, then restored to the same text without a keystroke: no longer the
        # writer's typing, so leaving leaves it.
        await page.fill('#mwseo_slug', 'Restore Me')
        await count_slug_edits()
        await page.evaluate("wp.data.dispatch('core/editor').editPost({ slug: 'other' })")
        await page.wait_for_timeout(100)
        await page.evaluate("wp.data.dispatch('core/editor').editPost({ slug: 'Restore Me' })")
        await page.wait_for_timeout(100)
        await page.locator('#mwseo_title').focus()
        await page.wait_for_timeout(200)
        check(await page.evaluate(STORE_SLUG) == 'Restore Me' and await page.evaluate(SLUG_EDITS) == 2,
              'typed, replaced and restored elsewhere: leaving the field writes nothing')
        # Typed, then saved while the field keeps focus (the save shortcut): WordPress stores the emoji
        # percent-encoded and the field shows the same text decoded. Leaving must not clean the saved slug.
        # Only discriminating where the client cleaner strips emoji (WordPress 6.4, run in CI); trunk's
        # cleaner keeps them, like the server. Checked locally against a 6.4-like cleaner: fails on c66defc.
        await page.fill('#mwseo_slug', 'final-🎾')
        await count_slug_edits()
        await page.evaluate("wp.data.dispatch('core/editor').savePost()")
        await page.wait_for_function("!wp.data.select('core/editor').isSavingPost() && !wp.data.select('core/editor').isEditedPostDirty()", timeout=30000)
        saved_raw = await page.evaluate(STORE_SLUG)
        same_text = await page.input_value('#mwseo_slug') == 'final-🎾' and await page.evaluate("document.activeElement.id") == 'mwseo_slug'
        await page.locator('#mwseo_title').focus()
        await page.wait_for_timeout(200)
        check(same_text and saved_raw != 'final-🎾' and await page.evaluate(STORE_SLUG) == saved_raw and await page.evaluate(SLUG_EDITS) == 0,
              f'typed, saved with focus ({saved_raw}), then left: the saved slug stays, nothing written')
        await page.fill('#mwseo_slug', 'alcaraz-wins-ao-2027')
        await page.locator('#mwseo_title').focus()

        # Collision: a taken slug is saved with a suffix, and the field shows exactly what was stored.
        await page.fill('#mwseo_slug', TAKEN)
        await page.locator('#mwseo_title').focus()
        await page.evaluate("wp.data.dispatch('core/editor').savePost()")
        await page.wait_for_function("!wp.data.select('core/editor').isSavingPost() && !wp.data.select('core/editor').isEditedPostDirty()", timeout=30000)
        stored = await page.evaluate("wp.data.select('core/editor').getCurrentPost().slug")
        check(stored == TAKEN + '-2' and await page.input_value('#mwseo_slug') == stored, f'a taken slug is stored with a suffix and the field shows it ({stored})')

        # Non-Latin slug: shown decoded, stored encoded by WordPress, and editing it does not damage it.
        await page.fill('#mwseo_slug', 'ジャパン決勝')
        await page.locator('#mwseo_title').focus()
        await page.evaluate("wp.data.dispatch('core/editor').savePost()")
        await page.wait_for_function("!wp.data.select('core/editor').isSavingPost() && !wp.data.select('core/editor').isEditedPostDirty()", timeout=30000)
        encoded = await page.evaluate("wp.data.select('core/editor').getCurrentPost().slug")
        await load_editor(page)
        await count_slug_edits()
        await open_sidebar(page)
        await tab(page, 'Snippet').click()
        await page.wait_for_timeout(300)
        check('%' in encoded and await page.input_value('#mwseo_slug') == 'ジャパン決勝', f'a non-Latin slug is stored encoded ({encoded[:24]}…) and shown readable')
        check(await page.evaluate(SLUG_EDITS) == 0 and not await page.evaluate("wp.data.select('core/editor').isEditedPostDirty()"), 'reopening the editor writes no slug')
        await page.locator('#mwseo_slug').focus()
        await page.keyboard.press('End')
        await page.keyboard.type('-recap')
        await page.locator('#mwseo_title').focus()
        await page.wait_for_timeout(200)
        check(await page.evaluate(STORE_SLUG) == 'ジャパン決勝-recap', 'adding to a non-Latin slug keeps its characters (no percent signs stripped)')
        await page.evaluate("wp.data.dispatch('core/editor').savePost()")
        await page.wait_for_function("!wp.data.select('core/editor').isSavingPost() && !wp.data.select('core/editor').isEditedPostDirty()", timeout=30000)
        await load_editor(page)
        await open_sidebar(page)
        await tab(page, 'Snippet').click()
        await page.wait_for_timeout(300)
        check(await page.input_value('#mwseo_slug') == 'ジャパン決勝-recap', 'the extended non-Latin slug survives saving and reloading')
        await page.evaluate("wp.data.dispatch('core/editor').editPost({ slug: 'alcaraz-wins-ao-2027' })")
        await page.evaluate("wp.data.dispatch('core/editor').savePost()")
        await page.wait_for_function("!wp.data.select('core/editor').isSavingPost()", timeout=30000)
        check(await page.locator('.mwseo-cmp__slug button, button:has-text("Edit the URL slug")').count() == 0, 'no more link to WordPress\'s own URL panel')

        # Published post and published page: the line under the field fits the post type.
        for post_id, wanted, label in ((PUBLISHED, 'normally sends visitors', 'published post'), (PAGE, 'does not redirect', 'published page'), (PRIVATE, 'does not redirect', 'private post')):
            await load_editor(page, post_id)
            await open_sidebar(page)
            await tab(page, 'Snippet').click()
            await page.wait_for_timeout(300)
            help_text = await page.evaluate("(() => { const f=document.getElementById('mwseo_slug'); const id=f && f.getAttribute('aria-describedby'); const h=id && document.getElementById(id); return h ? h.textContent : ''; })()")
            check(wanted in help_text, f'{label}: the help under the slug field, linked to it, says: {help_text[:70]}')

        # Scheduling a draft without a slug: WordPress makes the slug on that save; the field shows it.
        await load_editor(page, PLAIN)
        await open_sidebar(page)
        await tab(page, 'Snippet').click()
        await page.wait_for_timeout(300)
        before_sched = await page.input_value('#mwseo_slug')
        await page.evaluate("wp.data.dispatch('core/editor').editPost({ status: 'future', date: new Date(Date.now() + 30*86400000).toISOString() })")
        await page.evaluate("wp.data.dispatch('core/editor').savePost()")
        await page.wait_for_function("!wp.data.select('core/editor').isSavingPost() && !wp.data.select('core/editor').isEditedPostDirty()", timeout=30000)
        sched, sched_status = await page.evaluate("[wp.data.select('core/editor').getCurrentPost().slug, wp.data.select('core/editor').getCurrentPost().status]")
        check(sched_status == 'future' and before_sched == '' and sched.startswith('a-post-without-subheadings') and await page.input_value('#mwseo_slug') == sched, f'scheduling a draft without a slug: WordPress makes one ({sched}) and the field shows it')
        await load_editor(page)
        await open_sidebar(page)

        # Low stimulus: no red anywhere (all tabs, pseudo-elements included), no badge, quiet while typing.
        RED = """(() => { const out=[]; const red=v=>{const m=(v||'').match(/rgba?\\((\\d+), (\\d+), (\\d+)/); return m && +m[1]>180 && +m[2]<90 && +m[3]<90;};
            document.querySelectorAll('.mwseo-cmp, .mwseo-cmp *').forEach(e=>{[null,'::before','::after'].forEach(ps=>{const c=getComputedStyle(e,ps);
              [c.color,c.backgroundColor,c.borderTopColor].forEach(v=>{ if(red(v)) out.push((e.className||e.tagName)+(ps||'')+' '+v); });});}); return out; })()"""
        reds = []
        for name in TABS:
            await tab(page, name).click()
            await page.wait_for_timeout(200)
            reds += await page.evaluate(RED)
        check(not reds, 'no red in any tab, pseudo-elements included' + (': ' + '; '.join(reds[:3]) if reds else ''))
        check(await page.locator('button[aria-label="Manny Wenas SEO"] .components-badge, button[aria-label="Manny Wenas SEO"] [class*="count"]').count() == 0, 'no badge or count on the toolbar icon')
        # Quiet while typing: nothing in the sidebar outside the field being typed in changes per key
        # (overview, tab places, the whole panel's text, the Headings list, Trends and Search Console lines),
        # sampled after every key; after the pause it does change (control).
        SNAP = """(() => { const c=document.querySelector('.mwseo-cmp'); const o=c.querySelector('.mwseo-cmp__overview');
            const tabs=[...c.querySelectorAll('[role=tab]')].map(t=>{const r=t.getBoundingClientRect(); return Math.round(r.left)+','+Math.round(r.top);}).join(';');
            const panel=c.querySelector('[role=tabpanel]'); return JSON.stringify([o.innerText, o.offsetHeight, tabs, panel ? panel.innerText : '']); })()"""
        async def quiet_typing(label, type_into, keys):
            before = await page.evaluate(SNAP)
            changed_at = ''
            for i, key in enumerate(keys):
                await type_into(key)
                await page.wait_for_timeout(90)
                if not changed_at and await page.evaluate(SNAP) != before:
                    changed_at = f'after key {i + 1} ({key!r})'
            check(not changed_at, f'{label}: the sidebar stays as it was while typing {len(keys)} keys' + (' (changed ' + changed_at + ')' if changed_at else ''))
            await page.wait_for_timeout(PAUSE + 2500)
            check(await page.evaluate(SNAP) != before, f'{label}: after the pause the sidebar does update (control)')
        await tab(page, 'Focus').click()
        # A different keyphrase, so the score is sure to change after the pause.
        await page.locator('#mwseo_focus').click()
        await page.locator('#mwseo_focus').press('ControlOrMeta+a')
        await quiet_typing('keyphrase field', lambda k: page.keyboard.press(k), list('rankings'))
        # Typing a heading in the text: the Headings tab and the H2/H3 count wait for the pause.
        await tab(page, 'Headings').click()
        canvas = page.frame_locator('iframe[name="editor-canvas"]') if await page.locator('iframe[name="editor-canvas"]').count() else page
        heading = canvas.locator('h2.wp-block-heading', has_text='How the final turned').first
        await heading.click()
        await page.keyboard.press('End')
        await quiet_typing('a heading in the text', lambda k: page.keyboard.press(k), list(' late'))
        check('How the final turned late' in await page.locator('.mwseo-cmp__headings').inner_text(), 'the Headings list shows the edited heading after the pause')
        await page.evaluate("wp.data.dispatch('core/editor').savePost()")
        await page.wait_for_function("!wp.data.select('core/editor').isSavingPost()", timeout=30000)
        await tab(page, 'Focus').click()
        await page.fill('#mwseo_focus', 'Alcaraz Australian Open final')
        await page.wait_for_timeout(PAUSE + 1500)

        # Distraction-free mode through WordPress's own toggle, whichever this version has.
        toggled = await page.evaluate("""(() => { const ed=wp.data.dispatch('core/editor'), ep=wp.data.dispatch('core/edit-post');
            if (ed && ed.toggleDistractionFree) { ed.toggleDistractionFree(); return 'core/editor'; }
            if (ep && ep.toggleFeature) { ep.toggleFeature('distractionFree'); return 'core/edit-post'; } return ''; })()""")
        await page.wait_for_timeout(800)
        check(toggled != '' and await page.locator('.mwseo-cmp').count() == 0, f'distraction-free mode ({toggled}): Manny shows nothing')
        await page.evaluate("""(() => { const ed=wp.data.dispatch('core/editor'), ep=wp.data.dispatch('core/edit-post');
            if (ed && ed.toggleDistractionFree) { ed.toggleDistractionFree(); } else { ep.toggleFeature('distractionFree'); } })()""")
        await page.wait_for_timeout(800)
        await open_sidebar(page)

        await ctx.close()

        # Sticky overview, on a screen where the Checks tab scrolls: it stays fully visible below
        # WordPress's own sticky sidebar header, and keyboard focus is never hidden under either of them
        # (Shift+Tab from the bottom up through every Go to link).
        ctx = await browser.new_context(viewport={'width': 1280, 'height': 705})  # just above the 700 px limit where the overview stops being sticky
        page = await ctx.new_page()
        await login(page)
        await load_editor(page)
        await open_sidebar(page)
        await tab(page, 'Checks').click()
        await page.wait_for_timeout(300)
        # The scrolling element differs per WordPress version (the sidebar, or its wrapper in 6.4).
        scrolls = await page.evaluate("""(() => { let e=document.querySelector('.mwseo-cmp__overview').parentElement;
            while (e && e!==document.body) { const c=getComputedStyle(e); if (/auto|scroll/.test(c.overflowY) && e.scrollHeight>e.clientHeight) { e.scrollTop=99999; return e.scrollTop; } e=e.parentElement; }
            return 0; })()""")
        await page.wait_for_timeout(200)
        check(scrolls > 50, f'the Checks tab scrolls on this screen ({scrolls} px, control)')
        ring_shown = await page.evaluate("""(() => { const r=document.querySelector('.mwseo-cmp__ring').getBoundingClientRect();
            const hit=document.elementFromPoint(r.left+r.width/2, r.top+r.height/2); return !!hit && !!hit.closest('.mwseo-cmp__ring'); })()""")
        check(ring_shown, 'scrolled down: the score is still visible, not under the WordPress header')
        links = await page.locator('.mwseo-cmp__go').count()
        await page.locator('.mwseo-cmp__go').nth(links - 1).focus()
        hidden_at, wrong = [], []
        for n in range(links - 1, -1, -1):
            if n < links - 1:
                await page.keyboard.press('Shift+Tab')
                await page.wait_for_timeout(120)
            # Each step must land on the expected Go to link (the first one included), visible and uncovered.
            if not await page.evaluate(f"document.activeElement === document.querySelectorAll('.mwseo-cmp__go')[{n}]"):
                wrong.append(str(n))
            state = await page.evaluate(FOCUS_VISIBLE)
            if state != 'ok':
                hidden_at.append(f'link {n}: {state}')
        check(not wrong, f'Shift+Tab visits all {links} Go to links in order' + (': missed ' + ', '.join(wrong) if wrong else ''))
        check(not hidden_at, f'focus on each of them is in view and not covered' + (': ' + '; '.join(hidden_at[:2]) if hidden_at else ''))
        await ctx.close()
        ctx = await browser.new_context(viewport={'width': 1280, 'height': 900})
        page = await ctx.new_page()
        page.on('pageerror', lambda e: errors.append(str(e)))
        await login(page)
        await load_editor(page)
        await open_sidebar(page)

        # The tab is kept on the server: a new browser session shows it again; unknown values fall back.
        await tab(page, 'Advanced').click()
        await page.wait_for_timeout(PAUSE + 1000)
        await page.evaluate("wp.data.dispatch('core/editor').savePost()")
        await page.wait_for_timeout(2000)
        check(not errors, 'no script errors' + (': ' + ' | '.join(errors[:3]) if errors else ''))
        await ctx.close()
        ctx = await browser.new_context(viewport={'width': 1280, 'height': 900})
        page = await ctx.new_page()
        await login(page)
        await load_editor(page)
        await open_sidebar(page)
        check((await page.locator('.mwseo-cmp__tabs [aria-selected="true"]').inner_text()).strip() == 'Advanced', 'a new browser session shows the last chosen tab (Advanced) again')
        await page.evaluate("wp.data.dispatch('core/preferences').set('mwseo','companionTab','nonsense')")
        await page.wait_for_timeout(1500)
        await load_editor(page)
        await open_sidebar(page)
        check((await page.locator('.mwseo-cmp__tabs [aria-selected="true"]').inner_text()).strip() == 'Focus', 'an unknown saved tab falls back to Focus')

        # Go to: Headings with no headings: focus lands on the "no headings yet" line.
        await load_editor(page, PLAIN)
        await open_sidebar(page)
        await tab(page, 'Checks').click()
        await page.wait_for_timeout(300)
        await page.locator('.mwseo-cmp__go', has_text='Headings').first.click()
        await page.wait_for_timeout(600)
        check(await page.evaluate("document.activeElement.className") == 'mwseo-cmp__empty' and await page.evaluate(ARIA) == 'Headings', 'Go to: Headings without headings focuses the "no headings yet" line')
        await ctx.close()

        # A contributor cannot publish: WordPress offers no slug control for their draft, and neither does Manny.
        ctx = await browser.new_context(viewport={'width': 1280, 'height': 900})
        page = await ctx.new_page()
        await login(page, 'mwseo-contributor')
        await load_editor(page, CONTRIB_POST)
        await open_sidebar(page)
        await tab(page, 'Snippet').click()
        await page.wait_for_timeout(300)
        found = await page.evaluate("""(() => { const n=[...document.querySelectorAll('.mwseo-cmp__panel .mwseo-cmp__note')].find(e => /cannot be edited here/.test(e.textContent));
            const next=n && n.nextElementSibling; return [!!n, next && next.matches('.mwseo-cmp__checks--field') ? next.textContent : '']; })()""")
        check(await page.locator('#mwseo_slug').count() == 0 and found[0] and 'slug' in found[1].lower(),
              'contributor: no slug field, a line saying why, and the slug checks right under it: ' + found[1][:50])
        await ctx.close()

        # 600 px high: the overview scrolls along; a focused field stays in view and uncovered.
        ctx = await browser.new_context(viewport={'width': 1280, 'height': 600})
        page = await ctx.new_page()
        await login(page)
        await load_editor(page)
        await open_sidebar(page)
        check(await page.evaluate("getComputedStyle(document.querySelector('.mwseo-cmp__overview')).position") == 'static', '600 px: overview is not sticky')
        await tab(page, 'Snippet').click()
        await page.focus('#mwseo_desc')
        await page.wait_for_timeout(300)
        check(await page.evaluate(FOCUS_VISIBLE) == 'ok', '600 px: the focused description field is in view and uncovered (' + await page.evaluate(FOCUS_VISIBLE) + ')')
        await ctx.close()

        # 200% zoom. Chrome's page zoom doubles the device pixel ratio and halves the CSS width, which is
        # what this context does (640 x 450 CSS px at ratio 2 is a 1280 x 900 window at 200%).
        ctx = await browser.new_context(viewport={'width': 640, 'height': 450}, device_scale_factor=2)
        page = await ctx.new_page()
        await login(page)
        await load_editor(page)
        await open_sidebar(page)
        await tab(page, 'Focus').click()
        await tab(page, 'Focus').focus()
        await page.keyboard.press('Tab')
        if await page.evaluate("document.activeElement.getAttribute('role')") == 'tabpanel':
            await page.keyboard.press('Tab')
        await page.wait_for_timeout(300)
        check(await page.evaluate("document.activeElement.id") == 'mwseo_focus', '200% zoom: Tab from the tab list reaches the keyphrase field')
        STYLE = "(()=>{const c=getComputedStyle(document.getElementById('mwseo_focus')); return [c.outlineStyle,c.outlineWidth,c.outlineColor,c.boxShadow,c.borderColor].join('|');})()"
        focused_style = await page.evaluate(STYLE)
        check(await page.evaluate(FOCUS_VISIBLE) == 'ok', '200% zoom: the keyphrase field is in view and uncovered')
        await page.evaluate("document.activeElement.blur()")
        await page.wait_for_timeout(200)
        check(await page.evaluate(STYLE) != focused_style, '200% zoom: the field looks different with keyboard focus than without (a visible focus indicator)')
        await browser.close()
    print(f'{checks} checks, {len(failures)} failures', flush=True)
    sys.exit(1 if failures else 0)

asyncio.run(main())
