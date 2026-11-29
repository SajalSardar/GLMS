import { useEffect, useRef, useState } from 'react'
import { saveTeacherTrainingVideoProgress, type TeacherTrainingMyCourseVideo } from '@ttla/api-client'
import { useAuth } from '@ttla/auth'

declare global {
  interface Window {
    YT?: {
      Player: new (element: HTMLElement, options: Record<string, unknown>) => {
        getCurrentTime: () => number
        destroy: () => void
      }
      PlayerState: { PLAYING: number }
    }
    onYouTubeIframeAPIReady?: () => void
  }
}

// How often playback position is reported to the backend. The YouTube
// branch below polls getCurrentTime() on exactly this interval; the
// <video> element's timeupdate event fires ~4x/second instead, so the
// upload branch throttles itself to the same cadence rather than POSTing
// once per second of playback.
const PROGRESS_REPORT_INTERVAL_MS = 5000

let youtubeApiPromise: Promise<void> | null = null

function loadYouTubeApi(): Promise<void> {
  if (window.YT?.Player) return Promise.resolve()
  if (youtubeApiPromise) return youtubeApiPromise

  youtubeApiPromise = new Promise((resolve) => {
    const previousCallback = window.onYouTubeIframeAPIReady
    window.onYouTubeIframeAPIReady = () => {
      previousCallback?.()
      resolve()
    }
    const script = document.createElement('script')
    script.src = 'https://www.youtube.com/iframe_api'
    document.head.appendChild(script)
  })

  return youtubeApiPromise
}

export default function TeacherTrainingVideoPlayer({
  video,
  onProgressSaved,
}: {
  video: TeacherTrainingMyCourseVideo
  onProgressSaved: () => void
}) {
  const { token } = useAuth()
  const containerRef = useRef<HTMLDivElement>(null)
  const playerRef = useRef<{ getCurrentTime: () => number; destroy: () => void } | null>(null)
  const maxReportedRef = useRef(video.max_position_seconds)
  const lastReportedAtRef = useRef(0)
  const [, setStatus] = useState(video.progress_status)

  /**
   * Wall-clock throttle for the <video> element's timeupdate event, which
   * fires far more often than we want to hit the API. Kept separate from
   * reportProgress()'s monotonic-position guard, which exists for
   * correctness (never report backwards) rather than for rate limiting.
   */
  function reportProgressThrottled(positionSeconds: number) {
    const now = Date.now()
    if (now - lastReportedAtRef.current < PROGRESS_REPORT_INTERVAL_MS) return
    lastReportedAtRef.current = now

    reportProgress(positionSeconds)
  }

  function reportProgress(positionSeconds: number) {
    if (!token) return
    const rounded = Math.floor(positionSeconds)
    if (rounded <= maxReportedRef.current) return
    maxReportedRef.current = rounded

    saveTeacherTrainingVideoProgress(video.id, rounded, token).then((result) => {
      setStatus(result.data.status as 'not_started' | 'in_progress' | 'completed')
      if (result.data.status === 'completed') onProgressSaved()
    })
  }

  useEffect(() => {
    maxReportedRef.current = video.max_position_seconds
    lastReportedAtRef.current = 0
    setStatus(video.progress_status)

    if (video.source_type !== 'youtube' || !containerRef.current) return

    let interval: ReturnType<typeof setInterval> | null = null

    loadYouTubeApi().then(() => {
      if (!containerRef.current || !window.YT) return

      playerRef.current = new window.YT.Player(containerRef.current, {
        videoId: video.youtube_video_id,
        playerVars: { enablejsapi: 1 },
        events: {
          onStateChange: (event: { data: number }) => {
            if (window.YT && event.data === window.YT.PlayerState.PLAYING) {
              interval = setInterval(() => {
                if (playerRef.current) {
                  reportProgress(playerRef.current.getCurrentTime())
                }
              }, PROGRESS_REPORT_INTERVAL_MS)
            } else if (interval) {
              clearInterval(interval)
            }
          },
        },
      })
    })

    return () => {
      if (interval) clearInterval(interval)
      playerRef.current?.destroy()
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [video.id])

  if (video.source_type === 'youtube') {
    return (
      <div className="aspect-video w-full overflow-hidden rounded-lg bg-black">
        <div ref={containerRef} className="h-full w-full" />
      </div>
    )
  }

  return (
    <video
      key={video.id}
      className="aspect-video w-full rounded-lg bg-black"
      controls
      src={video.stream_url ?? undefined}
      onTimeUpdate={(event) => reportProgressThrottled(event.currentTarget.currentTime)}
    />
  )
}
