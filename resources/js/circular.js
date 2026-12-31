import { start } from './start';
import { recipient } from './compose/recipient';

// The "Add someone" field finds people the way the To field of a letter does.
start({ memberPicker: recipient });
