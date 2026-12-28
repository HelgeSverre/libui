/* Native ownership/text smoke test for Linux ASan + UBSan builds.
 * Build with cc -fsanitize=address,undefined -Ithird_party/libui-ng ... libui.so.
 * Run under xvfb with G_DEBUG=fatal-warnings and ASAN_OPTIONS=detect_leaks=0.
 * LeakSanitizer is disabled because GTK keeps process-global allocations.
 */
#include <assert.h>
#include <stdio.h>
#include <string.h>
#include <time.h>
#include <ui.h>

static int stale_timer_calls;

static int stale_timer(void *data)
{
	(void) data;
	++stale_timer_calls;
	return 0;
}

static int stop_timer(void *data)
{
	(void) data;
	uiQuit();
	return 0;
}

static void noop_menu_click(uiMenuItem *item, uiWindow *window, void *data)
{
	(void) item;
	(void) window;
	(void) data;
}

static void area_draw(uiAreaHandler *h, uiArea *a, uiAreaDrawParams *p)
{
	(void) h;
	(void) a;
	(void) p;
}

static void area_mouse(uiAreaHandler *h, uiArea *a, uiAreaMouseEvent *e)
{
	(void) h;
	(void) a;
	(void) e;
}

static void area_mouse_crossed(uiAreaHandler *h, uiArea *a, int left)
{
	(void) h;
	(void) a;
	(void) left;
}

static void area_drag_broken(uiAreaHandler *h, uiArea *a)
{
	(void) h;
	(void) a;
}

static int area_key(uiAreaHandler *h, uiArea *a, uiAreaKeyEvent *e)
{
	(void) h;
	(void) a;
	(void) e;
	return 0;
}

static void area_scroll(uiAreaHandler *h, uiArea *a, uiAreaMouseScrollEvent *e)
{
	(void) h;
	(void) a;
	(void) e;
}

typedef struct table_handler_ctx {
	uiTableModelHandler handler;
	uiImage *icon;
} table_handler_ctx;

static int table_num_columns(uiTableModelHandler *mh, uiTableModel *m)
{
	(void) mh;
	(void) m;
	return 2;
}

static uiTableValueType table_column_type(uiTableModelHandler *mh, uiTableModel *m, int column)
{
	(void) mh;
	(void) m;
	return column == 1 ? uiTableValueTypeImage : uiTableValueTypeString;
}

static int table_num_rows(uiTableModelHandler *mh, uiTableModel *m)
{
	(void) mh;
	(void) m;
	return 2;
}

static uiTableValue *table_cell_value(uiTableModelHandler *mh, uiTableModel *m, int row, int column)
{
	table_handler_ctx *ctx = (table_handler_ctx *) mh;
	(void) m;
	if (column == 1) {
		return uiNewTableValueImage(ctx->icon);
	}
	return uiNewTableValueString(row == 0 ? "Ada" : "Alan");
}

static void table_set_cell_value(uiTableModelHandler *mh, uiTableModel *m, int row, int column, const uiTableValue *val)
{
	(void) mh;
	(void) m;
	(void) row;
	(void) column;
	(void) val;
}

int main(void)
{
	uiInitOptions options = {0};
	options.Size = sizeof options;
	const char *error = uiInit(&options);
	if (error != NULL) {
		fprintf(stderr, "uiInit: %s\n", error);
		uiFreeInitError(error);
		return 1;
	}

	/* Menus must be built before the first window is created. */
	uiMenu *file_menu = uiNewMenu("File");
	uiMenuItem *open_item = uiMenuAppendItem(file_menu, "Open");
	uiMenuItemDisable(open_item);
	uiMenuItemEnable(open_item);
	uiMenuItemOnClicked(open_item, noop_menu_click, NULL);
	uiMenuItem *check_item = uiMenuAppendCheckItem(file_menu, "Wrap");
	assert(uiMenuItemChecked(check_item) == 0);
	uiMenuItemSetChecked(check_item, 1);
	assert(uiMenuItemChecked(check_item) != 0);
	uiMenuAppendSeparator(file_menu);
	uiMenuAppendPreferencesItem(file_menu);
	uiMenuAppendAboutItem(file_menu);
	uiMenuAppendQuitItem(file_menu);

	uiWindow *menu_window = uiNewWindow("Menu", 200, 120, 1);
	uiControlDestroy(uiControl(menu_window));

	for (int iteration = 0; iteration < 200; ++iteration) {
		uiBox *first = uiNewVerticalBox();
		uiBox *second = uiNewVerticalBox();
		uiButton *button = uiNewButton("child");
		uiBoxAppend(first, uiControl(button), 0);
		uiBoxDelete(first, 0);
		uiBoxAppend(second, uiControl(button), 0);
		uiControlDestroy(uiControl(first)); /* never parented */
		uiControlDestroy(uiControl(second)); /* destroys its child */

		uiWindow *window = uiNewWindow("Ownership", 100, 100, 0);
		uiBox *root = uiNewVerticalBox();
		uiBox *titlebar = uiNewHorizontalBox();
		uiGroup *group = uiNewGroup("Group");
		uiTab *tab = uiNewTab();
		uiEntry *detached = uiNewEntry();
		uiTabAppend(tab, "Page", uiControl(detached));
		uiTabDelete(tab, 0);
		uiEntrySetText(detached, "detached and still live");
		uiGroupSetChild(group, uiControl(tab));
		uiBoxAppend(root, uiControl(titlebar), 0);
		uiBoxAppend(root, uiControl(group), 1);
		uiWindowSetChild(window, uiControl(root));
		uiWindowSetTitlebar(window, uiControl(titlebar));
		uiWindowSetTitlebar(window, NULL);
		uiControlDestroy(uiControl(window));
		uiControlDestroy(uiControl(detached));

		/* Table + TableModel + Image lifecycle (destroy table before model and image). */
		unsigned char rgba[16] = {
			255, 0, 0, 255, 0, 255, 0, 255,
			0, 0, 255, 255, 255, 255, 255, 255,
		};
		uiImage *icon = uiNewImage(2.0, 2.0);
		uiImageAppend(icon, rgba, 2, 2, 8);
		table_handler_ctx th = {
			.handler = {
				.NumColumns = table_num_columns,
				.ColumnType = table_column_type,
				.NumRows = table_num_rows,
				.CellValue = table_cell_value,
				.SetCellValue = table_set_cell_value,
			},
			.icon = icon,
		};
		uiTableModel *model = uiNewTableModel(&th.handler);
		uiTableParams table_params = {0};
		table_params.Model = model;
		table_params.RowBackgroundColorModelColumn = -1;
		uiTable *table = uiNewTable(&table_params);
		uiTableAppendTextColumn(table, "Name", 0, uiTableModelColumnNeverEditable, NULL);
		uiTableAppendImageColumn(table, "Icon", 1);
		uiTableModelRowChanged(model, 0);
		uiControlDestroy(uiControl(table));
		uiFreeTableModel(model);
		uiFreeImage(icon);

		/* OpenTypeFeatures: Add, Get, Remove last sorted entry ('smcp' > 'liga'), Free. */
		uiOpenTypeFeatures *otf = uiNewOpenTypeFeatures();
		uiOpenTypeFeaturesAdd(otf, 'l', 'i', 'g', 'a', 1);
		uiOpenTypeFeaturesAdd(otf, 's', 'm', 'c', 'p', 1);
		uint32_t otf_val = 0;
		assert(uiOpenTypeFeaturesGet(otf, 'l', 'i', 'g', 'a', &otf_val) != 0 && otf_val == 1);
		uiOpenTypeFeaturesRemove(otf, 's', 'm', 'c', 'p');
		assert(uiOpenTypeFeaturesGet(otf, 's', 'm', 'c', 'p', &otf_val) == 0);
		assert(uiOpenTypeFeaturesGet(otf, 'l', 'i', 'g', 'a', &otf_val) != 0 && otf_val == 1);
		uiFreeOpenTypeFeatures(otf);

		/* DateTimePicker struct tm set/get round-trip. */
		uiDateTimePicker *picker = uiNewDateTimePicker();
		struct tm set_tm = {0};
		set_tm.tm_year = 2025 - 1900;
		set_tm.tm_mon = 6 - 1;
		set_tm.tm_mday = 15;
		set_tm.tm_hour = 14;
		set_tm.tm_min = 30;
		set_tm.tm_sec = 45;
		set_tm.tm_isdst = -1;
		uiDateTimePickerSetTime(picker, &set_tm);
		struct tm got_tm = {0};
		uiDateTimePickerTime(picker, &got_tm);
		assert(got_tm.tm_year == set_tm.tm_year);
		assert(got_tm.tm_mon == set_tm.tm_mon);
		assert(got_tm.tm_mday == set_tm.tm_mday);
		assert(got_tm.tm_hour == set_tm.tm_hour);
		assert(got_tm.tm_min == set_tm.tm_min);
		assert(got_tm.tm_sec == set_tm.tm_sec);
		uiControlDestroy(uiControl(picker));

		/* Area and scrolling Area lifecycle. */
		uiAreaHandler area_handler = {
			.Draw = area_draw,
			.MouseEvent = area_mouse,
			.MouseCrossed = area_mouse_crossed,
			.DragBroken = area_drag_broken,
			.KeyEvent = area_key,
			.MouseScrolled = area_scroll,
		};
		uiArea *area = uiNewArea(&area_handler);
		uiAreaQueueRedrawAll(area);
		uiControlDestroy(uiControl(area));

		uiArea *scrolling = uiNewScrollingArea(&area_handler, 400, 300);
		uiAreaSetSize(scrolling, 800, 600);
		uiAreaScrollTo(scrolling, 0.0, 100.0, 200.0, 150.0);
		uiAreaQueueRedrawAll(scrolling);
		uiControlDestroy(uiControl(scrolling));

		uiAttributedString *text = uiNewAttributedString("A\xF0\x9F\x98\x80Z");
		uiAttributedStringInsertAtUnattributed(text, "\xF0\x9F\x91\xA9\xE2\x80\x8D\xF0\x9F\x92\xBB", 5);
		uiAttributedStringDelete(text, 1, 5);
		assert(strcmp(uiAttributedStringString(text), "A\xF0\x9F\x91\xA9\xE2\x80\x8D\xF0\x9F\x92\xBBZ") == 0);
		uiAttributedStringSetAttribute(text, uiNewSizeAttribute(14), 0, 1);
		uiAttributedStringSetAttribute(text, uiNewSizeAttribute(14), 1, uiAttributedStringLen(text));
		uiFontDescriptor font = {0};
		font.Family = "Sans";
		font.Size = 14;
		font.Weight = uiTextWeightNormal;
		font.Italic = uiTextItalicNormal;
		font.Stretch = uiTextStretchNormal;
		uiDrawTextLayoutParams params = {0};
		params.String = text;
		params.DefaultFont = &font;
		params.Width = 200;
		params.Align = uiDrawTextAlignLeft;
		uiDrawTextLayout *layout = uiDrawNewTextLayout(&params);
		double width, height;
		uiDrawTextLayoutExtents(layout, &width, &height);
		assert(width >= 0 && height > 0);
		uiDrawFreeTextLayout(layout);
		uiFreeAttributedString(text);
		uiFreeAttribute(uiNewSizeAttribute(14));
		uiDrawPath *path = uiDrawNewPath(uiDrawFillModeWinding);
		uiDrawPathAddRectangle(path, 0, 0, 10, 10);
		uiDrawPathEnd(path);
		uiDrawFreePath(path);
	}
	/* uiUninit must remove the GLib source before freeing its timer data. */
	uiTimer(1, stale_timer, NULL);
	uiUninit();
	error = uiInit(&options);
	assert(error == NULL);
	uiTimer(10, stop_timer, NULL);
	uiMain();
	assert(stale_timer_calls == 0);
	uiUninit();
	puts("PASS: 200 native ownership/text/table/menu/area/picker cycles and timer source teardown");
	return 0;
}
