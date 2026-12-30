@php($paths = [
  'home' => 'M3 11l9-7 9 7M5 9.5V20h5v-6h4v6h5V9.5', 'people' => 'M16 19v-1a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v1M9.5 10.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7M21 19v-1a4 4 0 0 0-3-3.8M15.5 3.7a3.5 3.5 0 0 1 0 6.6',
  'truck' => 'M2 6h12v10H2zM14 9h4l4 4v3h-8zM6.5 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4M17.5 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4', 'bill' => 'M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2zM9 8h6M9 12h6',
  'chart' => 'M4 20V10M10 20V4M16 20v-8M22 20H2', 'partners' => 'M12 3a9 9 0 1 0 9 9h-9zM16 3.5A9 9 0 0 1 20.5 8H16z', 'user' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1',
  'exit' => 'M14 4h5v16h-5M10 8l-4 4 4 4M6 12h9', 'plus' => 'M12 5v14M5 12h14', 'box' => 'M3 7.5L12 3l9 4.5v9L12 21l-9-4.5zM3 7.5l9 4.5 9-4.5M12 12v9', 'cash' => 'M2 6h20v12H2zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6M5.5 9v.01M18.5 15v.01',
  'edit' => 'M4 20h4L19 9l-4-4L4 16zM13 7l4 4', 'back' => 'M9 5l7 7-7 7', 'next' => 'M15 5l-7 7 7 7', 'search' => 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14M16 16l5 5', 'cancel' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18M9 9l6 6M15 9l-6 6',
  'clock' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18M12 7v5l3 2',
])
<svg width="{{ $size ?? 22 }}" height="{{ $size ?? 22 }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $paths[$icon] }}"/></svg>
