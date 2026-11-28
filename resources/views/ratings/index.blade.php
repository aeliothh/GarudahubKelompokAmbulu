
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rating Saya - Garuda Hub</title>

    <style nonce="{{ $cspNonce }}">
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: Arial, sans-serif;
        }

        body {
            background: #f3f4f6;
            color: #1f2937;
        }

        .navbar {
            background: #172554;
            color: white;
            padding: 18px 8%;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .navbar h2 {
            font-size: 21px;
        }

        .navbar a {
            color: white;
            text-decoration: none;
            font-size: 14px;
        }

        .container {
            max-width: 1000px;
            margin: 40px auto;
            padding: 0 20px;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #172554;
            text-decoration: none;
            font-size: 14px;
            font-weight: bold;
        }

        .card {
            background: white;
            padding: 28px;
            border-radius: 10px;
            border: 1px solid #e5e7eb;
            margin-bottom: 22px;
        }

        h1 {
            color: #172554;
            font-size: 27px;
            margin-bottom: 20px;
        }

        h2 {
            color: #172554;
            font-size: 19px;
            margin-bottom: 16px;
        }

        .summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }

        .summary-item {
            background: #f9fafb;
            padding: 20px;
            border-radius: 8px;
        }

        .summary-item span {
            display: block;
            color: #6b7280;
            font-size: 13px;
            margin-bottom: 10px;
        }

        .summary-item strong {
            display: block;
            color: #172554;
            font-size: 25px;
        }

        .stars {
            color: #f59e0b;
            letter-spacing: 2px;
            font-size: 20px;
        }

        .rating-item {
            padding: 20px;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            margin-bottom: 15px;
        }

        .rating-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 15px;
            flex-wrap: wrap;
        }

        .rating-header strong {
            color: #172554;
            font-size: 16px;
        }

        .rating-meta {
            color: #6b7280;
            font-size: 13px;
            margin-top: 8px;
        }

        .review {
            color: #4b5563;
            font-size: 14px;
            line-height: 1.7;
            margin-top: 15px;
            white-space: pre-line;
        }

        .empty {
            text-align: center;
            color: #6b7280;
            padding: 35px 15px;
            background: #f9fafb;
            border-radius: 8px;
        }

        .pagination {
            margin-top: 20px;
        }

        @media (max-width: 600px) {
            .navbar {
                padding: 16px 5%;
            }

            .container {
                margin-top: 25px;
            }

            .card {
                padding: 20px;
            }

            h1 {
                font-size: 22px;
            }
        }
    </style>
</head>

<body>

    <nav class="navbar">
        <h2>Garuda Hub</h2>
        <a href="{{ route('dashboard') }}">Dashboard</a>
    </nav>

    <main class="container">

        <a href="{{ route('dashboard') }}" class="back-link">
            &larr; Kembali ke Dashboard
        </a>

        <h1>Rating Saya</h1>

        <!-- Ringkasan rating -->
        <section class="card">

            <h2>Ringkasan Penilaian</h2>

            <div class="summary">

                <div class="summary-item">
                    <span>Rata-rata Rating</span>

                    <strong>
                        {{ number_format($averageRating ?? 0, 1) }}/5
                    </strong>

                    <div class="stars">
                        @for ($i = 1; $i <= 5; $i++)
                            {{ $i <= round($averageRating ?? 0) ? '★' : '☆' }}
                        @endfor
                    </div>
                </div>

                <div class="summary-item">
                    <span>Total Rating Diterima</span>

                    <strong>{{ $totalRatings }}</strong>
                </div>

            </div>

        </section>

        <!-- Daftar rating -->
        <section class="card">

            <h2>Riwayat Penilaian</h2>

            @forelse ($ratings as $rating)

                <div class="rating-item">

                    <div class="rating-header">

                        <div>
                            <strong>
                                {{ $rating->project->judul }}
                            </strong>

                            <p class="rating-meta">
                                Dari klien: {{ $rating->client->nama }}
                            </p>
                        </div>

                        <div>
                            <div class="stars">
                                @for ($i = 1; $i <= 5; $i++)
                                    {{ $i <= $rating->rating ? '★' : '☆' }}
                                @endfor
                            </div>

                            <p class="rating-meta">
                                {{ $rating->rating }}/5
                            </p>
                        </div>

                    </div>

                    <p class="review">
                        {{ $rating->review ?: 'Klien tidak memberikan ulasan.' }}
                    </p>

                    <p class="rating-meta">
                        Diberikan pada:
                        {{ $rating->created_at->format('d M Y H:i') }}
                    </p>

                </div>

            @empty

                <div class="empty">
                    <h3>Belum Ada Rating</h3>

                    <p class="rating-meta">
                        Kamu belum menerima penilaian dari klien.
                        Rating akan muncul setelah klien memberikan penilaian
                        pada proyek yang telah selesai.
                    </p>
                </div>

            @endforelse

            <div class="pagination">
                {{ $ratings->links() }}
            </div>

        </section>

    </main>

</body>
</html>
