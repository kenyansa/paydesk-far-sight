import '@testing-library/jest-dom';
import { configure } from '@testing-library/react';
import '@/i18n';

// findBy*/waitFor default to 1 s; some tests wait on real timers (the 350 ms
// search debounce) and CI runners can be slow, so allow more headroom.
configure({ asyncUtilTimeout: 3000 });
