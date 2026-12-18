<?php

/*
 * Helpers for the Modularity editor (admin.php?page=modularity-editor).
 */

/**
 * Open the Modularity editor from a post's edit screen.
 */
function openModularityEditor($page)
{
    return $page
        ->click('#modularity-tabs a[href*="page=modularity-editor"]')
        ->assertSee('Modularity editor');
}

/**
 * The post type that environment/seed.php creates for the archive modules and
 * post type modules tests. It has one post, "E2E Post" (slug e2e-post).
 */
const E2E_POST_TYPE = 'e2e-post-type';

/**
 * Log in and open the Modularity editor for a post type's archive, through
 * "Archive modules" ("Arkivmoduler") in the post type's admin menu.
 */
function openArchiveModulesEditor(string $postType)
{
    return openEditorFromPostTypeMenu($postType, 'a[href*="id=archive-%s"]', 'archive-' . $postType);
}

/**
 * Log in and open the Modularity editor for every single post of a post type,
 * through "Post type modules" ("Posttyp moduler") in the post type's admin menu.
 */
function openPostTypeModulesEditor(string $postType)
{
    return openEditorFromPostTypeMenu($postType, 'a[href$="page=modularity-editor-single-%s"]', 'single-' . $postType);
}

/**
 * Open a Modularity editor from a link in a post type's admin submenu, and
 * check that it edits the given id (shown in the editor's title).
 *
 * @param string $link Selector for the link in the submenu; %s is the post type.
 */
function openEditorFromPostTypeMenu(string $postType, string $link, string $editorId)
{
    $menu = sprintf('#menu-posts-%s', $postType);

    return loginAsSuperadmin()
        // Opening the post type's list expands its submenu, so the link is visible.
        ->click($menu . ' > a')
        ->click($menu . ' .wp-submenu ' . sprintf($link, $postType))
        ->assertSee('Modularity editor')
        ->assertSee($editorId);
}

/**
 * Add a Text module to an area in the open Modularity editor. The module
 * shows in the area afterwards; the editor still has to be saved.
 */
function addTextModule($page, string $areaId, string $title, string $content)
{
    dragModuleToArea($page, 'mod-text', $areaId);
    openModuleForm($page, $areaId);

    $page->withinFrame('.modularity-modal-iframe', function ($frame) use ($title, $content) {
        $frame->assertSee('Add new Text');

        suspendAutosave(waitForPageLoad($frame))
            ->fill('[name="post_title"]', $title)
            // Use the "Code" tab: the Visual editor hides the #content textarea.
            ->click('#content-html')
            ->fill('#content', $content)
            ->click('#publish');
    });

    return $page->assertSee($title);
}

/**
 * Drag a module from "Enabled modules" into a module area.
 *
 * Modularity uses jQuery UI drag-and-drop, which Playwright's drag() can't
 * drive reliably: it scrolls between pressing and moving, and jQuery UI then
 * never starts the drag. Dispatching the mouse events in the page, positioned
 * from the layout, runs Modularity's real drop handling without that problem.
 */
function dragModuleToArea($page, string $moduleId, string $areaId)
{
    $source = sprintf('.modularity-js-draggable[data-module-id="%s"]', $moduleId);
    $target = sprintf('[data-area-id="%s"]', $areaId);

    // Modularity makes the modules draggable once the page has loaded.
    waitForPageLoad($page)->assertPresent($source)->assertPresent($target);

    $sourceJs = json_encode($source);
    $targetJs = json_encode($target);

    $page->script(<<<JS
        () => {
            const \$ = window.jQuery;
            const source = \$($sourceJs), target = \$($targetJs);
            const center = (el) => ({
                x: el.offset().left + el.outerWidth() / 2,
                y: el.offset().top + el.outerHeight() / 2,
            });
            const from = center(source), to = center(target);
            const fire = (el, type, p) => el.dispatchEvent(new MouseEvent(type, {
                bubbles: true, cancelable: true, view: window, button: 0,
                buttons: type === 'mouseup' ? 0 : 1,
                clientX: p.x - window.scrollX, clientY: p.y - window.scrollY,
            }));

            fire(source[0], 'mousedown', from);
            for (let i = 1; i <= 20; i++) {
                fire(document, 'mousemove', {
                    x: from.x + (to.x - from.x) * i / 20,
                    y: from.y + (to.y - from.y) * i / 20,
                });
            }
            fire(target[0], 'mouseup', to);
        }
        JS);

    return $page->assertPresent(moduleEditLinkSelector($areaId));
}

/**
 * Open the form of the module just dropped in an area. The form opens in an
 * iframe modal (.modularity-modal-iframe).
 */
function openModuleForm($page, string $areaId)
{
    $selector = json_encode(moduleEditLinkSelector($areaId));

    // Clicked in the page: the link isn't reliably clickable through Playwright.
    $page->script("() => document.querySelector($selector).click()");

    return $page;
}

/**
 * The id of the post open in the Modularity editor (its ?id= parameter).
 */
function modularityEditorPostId($page): string
{
    return (string) $page->script("() => new URLSearchParams(location.search).get('id')");
}

function moduleEditLinkSelector(string $areaId): string
{
    return sprintf('[data-area-id="%s"] a.modularity-js-thickbox-open', $areaId);
}
