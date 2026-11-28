export const officialPublication = process.env.TONY_STACKCP === 'true' && process.env.TONY_GITHUB_PAGES !== 'true';
export const privateRobots = {index: false, follow: false};
export const publicRobots = officialPublication ? {index: true, follow: true} : privateRobots;
