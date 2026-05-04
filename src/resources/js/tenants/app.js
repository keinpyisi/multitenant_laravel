import './bootstrap';

// import component from './components/component';
//For Dark and Light Mode
//import dashboardCard04 from './components/dashboard-card-04';
// import.meta.glob(['./**/**/*.js', './**/*.js', , '!./app.js'], { eager: true });
import.meta.glob(
  [
    './**/**/*.js',
    // ⛔ excludes (paths are relative to this file's folder: resources/js/tenants)
    //'!./app.js',
  ],
  { eager: true },
);
