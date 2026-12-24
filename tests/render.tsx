import { renderToStaticMarkup } from 'react-dom/server';
import { Markdown } from '../src/Markdown';

export const html = (text: string) => renderToStaticMarkup(<Markdown text={text} />);
