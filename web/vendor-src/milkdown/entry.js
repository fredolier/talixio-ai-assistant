// The third-party part of the Markdown editor: Milkdown (without its ready-made Crepe interface) and what web/public/mdedit.js
// takes from ProseMirror. Nothing of Talixio here: a change of mdedit.js needs no build.
export { Editor, rootCtx, defaultValueCtx, editorViewCtx, editorViewOptionsCtx, remarkStringifyOptionsCtx, commandsCtx,
  parserCtx, preserveSourceCtx } from '@milkdown/kit/core';
export * as commonmark from '@milkdown/kit/preset/commonmark';
export * as gfm from '@milkdown/kit/preset/gfm';
export { history } from '@milkdown/kit/plugin/history';
export { clipboard } from '@milkdown/kit/plugin/clipboard';
export { $remark, $markSchema, $nodeSchema, $prose, $view, $inputRule, getMarkdown } from '@milkdown/kit/utils';
export { Plugin, PluginKey, TextSelection } from '@milkdown/kit/prose/state';
export { Decoration, DecorationSet } from '@milkdown/kit/prose/view';
export { toggleMark, lift, setBlockType, wrapIn } from '@milkdown/kit/prose/commands';
export { markRule } from '@milkdown/kit/prose';
export { undo, redo, undoDepth, redoDepth } from '@milkdown/kit/prose/history';
export { selectedRect, deleteRow, deleteColumn, deleteTable } from '@milkdown/kit/prose/tables';
export { search, SearchQuery, setSearchState, findNext, findPrev, replaceNext, replaceAll, getMatchHighlights } from 'prosemirror-search';
