import { codeEditorFormComponent } from './codemirror-alpine.js';
import assistantMessage from './components/assistantMessage.js';
import loadHighlightTheme from './highlightTheme.js';

window.codeEditorFormComponent = codeEditorFormComponent;

document.addEventListener('alpine:init', () => {
    window.Alpine.data('assistantMessage', assistantMessage);
});

document.addEventListener('alpine:initialized', () => {
    window.Alpine.effect(() => loadHighlightTheme(window.Flux.dark));
});
